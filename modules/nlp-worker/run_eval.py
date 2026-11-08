#!/usr/bin/env python3
"""SIMA offline NLP evaluation runner.

Pipeline (per the SIMA artifact handshake contract):

    eval_input.json  ->  python run_eval.py --input=... --output=...
                        ->  eval_result.json

The runner:
  1. Validates the input artifact against the JSON schema (no external schema
     load — schemas are bundled in ``schema/``).
  2. Tokenizes and extracts skills for every candidate using a canonical taxonomy.
  3. Scores each candidate against the job's required skills and experience band.
  4. Ranks the top N candidates and emits the result artifact.

Exit code 0 on success; non-zero on validation/processing error.
"""

from __future__ import annotations

import argparse
import json
import os
import sys
import traceback
from datetime import datetime, timezone
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
SCHEMAS_DIR = BASE_DIR / "schema"

from worker.normalizer import tokenizer_name, normalize, token_set
from worker.skill_mapper import (
    TAXONOMY_VERSION,
    extract_skills,
)
from worker.scorer import score_candidate, rank


def load_schema(filename: str) -> dict:
    path = SCHEMAS_DIR / f"{filename}.schema.json"
    if not path.is_file():
        raise FileNotFoundError(f"Schema not found: {path}")
    return json.loads(path.read_text(encoding="utf-8"))


def validate(payload: dict, schema: dict) -> list[str]:
    """Validate the payload against the bundled JSON schema.

    Implemented without an external dependency so the worker stays runnable on
    a bare workstation. The checks mirror the schema's `required`, `type`,
    `const` and `minimum` constraints for the fields the handshake relies on.
    """
    errors: list[str] = []
    properties = schema.get("properties", {})

    for field in schema.get("required", []):
        if field not in payload or payload[field] in (None, ""):
            errors.append(f"{field}: required field is missing or empty")

    for field, spec in properties.items():
        if field not in payload or payload[field] is None:
            continue
        value = payload[field]

        if "const" in spec and value != spec["const"]:
            errors.append(f"{field}: must be '{spec['const']}'")
        if "type" in spec and not _type_matches(value, spec["type"]):
            errors.append(f"{field}: expected type {spec['type']}")
        if "minLength" in spec and isinstance(value, str) and len(value) < spec["minLength"]:
            errors.append(f"{field}: must be at least {spec['minLength']} characters")
    if isinstance(payload.get("candidates"), list):
        candidate_schema = properties.get("candidates", {}).get("items", {})
        for index, candidate in enumerate(payload["candidates"]):
            if not isinstance(candidate, dict):
                errors.append(f"candidates[{index}]: must be an object")
                continue
            for field in candidate_schema.get("required", []):
                if field not in candidate or candidate[field] is None:
                    errors.append(f"candidates[{index}].{field}: required field is missing")

    if isinstance(payload.get("job"), dict):
        job_schema = properties.get("job", {}).get("properties", {})
        job = payload["job"]
        for field in properties.get("job", {}).get("required", []):
            if field not in job:
                errors.append(f"job.{field}: required field is missing")
        for field, spec in job_schema.items():
            if field not in job or job[field] is None:
                continue
            if "type" in spec and not _type_matches(job[field], spec["type"]):
                errors.append(f"job.{field}: expected type {spec['type']}")

    return errors


def _type_matches(value: object, expected: str | list) -> bool:
    expected_types = {
        "string": (str,),
        "number": (int, float),
        "integer": (int,),
        "boolean": (bool,),
        "array": (list,),
        "object": (dict,),
        "null": (type(None),),
    }

    if isinstance(expected, list):
        return any(_type_matches(value, item) for item in expected)

    if expected not in expected_types:
        return True

    if expected in ("number", "integer") and isinstance(value, bool):
        return False

    return isinstance(value, expected_types[expected])


def build_result(
    input_data: dict,
    candidate_scored: list[dict],
    top_ranking: list[dict],
) -> dict:
    return {
        "schema_version": "1.0",
        "artifact_type": "sima.eval.result",
        "job_id": input_data["job_id"],
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "processor": {
            "name": "sima-nlp-worker",
            "version": "1.0.0",
            "tokenizer": tokenizer_name(),
            "skill_taxonomy_version": TAXONOMY_VERSION,
        },
        "candidates": candidate_scored,
        "ranking": top_ranking,
    }


def process_job(job: dict, candidates: list[dict]) -> tuple[list[dict], list[dict]]:
    required_skills = [s for s in job.get("required_skills", []) if s]
    min_experience = job.get("min_experience_years")

    scored: list[dict] = []
    scored_pairs: list[tuple[str, float]] = []

    for raw in candidates:
        external_id = str(raw.get("external_id") or "")
        declared = raw.get("declared_skills") or raw.get("skills") or []
        body = raw.get("raw_text") or ""
        declared_norm = [normalize(label) for label in declared if label]

        skills = extract_skills(body, declared=declared_norm)
        score, matched, missing = score_candidate(
            candidate_skills=skills,
            required_skills=required_skills,
            candidate_experience=raw.get("experience_years"),
            min_experience_years=min_experience,
        )

        tokens = len(set(token_set(body)))

        scored.append({
            "external_id": external_id,
            "full_name": raw.get("full_name"),
            "skills": skills,
            "matched_skills": matched,
            "missing_skills": missing,
            "score": score,
            "experience_years": raw.get("experience_years"),
            "tokens": tokens,
            "normalized_summary": truncate(normalize(body))[:280],
        })

        scored_pairs.append((external_id, score))

    ranking = rank(scored_pairs, limit=5)

    return scored, ranking


def truncate(text: str, width: int = 280) -> str:
    if len(text) <= width:
        return text
    return text[:width - 1] + "…"


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="SIMA offline NLP evaluation runner")
    parser.add_argument("--input", required=True, help="Path to eval_input.json")
    parser.add_argument("--output", required=True, help="Path for eval_result.json")
    args = parser.parse_args(argv)

    input_path = Path(args.input)
    if not input_path.is_file():
        print(f"ERROR: input file not found: {input_path}", file=sys.stderr)
        return 2

    try:
        payload = json.loads(input_path.read_text(encoding="utf-8"))
    except json.JSONDecodeError as exc:
        print(f"ERROR: invalid JSON in {input_path}: {exc}", file=sys.stderr)
        return 3

    if payload.get("artifact_type") == "sima.eval.input":
        payload.setdefault("schema_version", "1.0")
        if payload.get("schema_version") != "1.0":
            print("ERROR: invalid schema_version", file=sys.stderr)
            return 4
        schema = load_schema("eval_input")
        errors = validate(payload, schema)
        if errors:
            print("ERROR: schema validation failed:", file=sys.stderr)
            for err in errors:
                print(f"  - {err}", file=sys.stderr)
            return 5

    candidates = payload.get("candidates") or []
    if not candidates:
        print("ERROR: no candidates in input artifact", file=sys.stderr)
        return 6

    try:
        scored, ranking = process_job(payload.get("job", {}), candidates)
    except Exception as exc:  # noqa: BLE001
        print(f"ERROR: processing failed: {exc}", file=sys.stderr)
        traceback.print_exc()
        return 7

    result = build_result(payload, scored, ranking)

    out_dir = Path(args.output).parent
    out_dir.mkdir(parents=True, exist_ok=True)

    json.dump(result, out_dir.joinpath(Path(args.output).name).open("w", encoding="utf-8"),
              indent=2, ensure_ascii=False)

    print(
        f"Wrote {args.output}: "
        f"{len(scored)} candidates, "
        f"{len(ranking)} ranked."
    )

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
