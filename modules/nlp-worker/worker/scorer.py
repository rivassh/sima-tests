"""Match scoring for the SIMA offline artifact handshake.

The score is a deterministic weighted overlap between the candidate skill set
and the job requirements. It is intentionally simple and explainable: every
ranking entry can be reproduced by hand from the artifact pair.
"""

from __future__ import annotations

SKILL_WEIGHT = 70.0
EXPERIENCE_WEIGHT = 30.0
MAX_EXPERIENCE_YEARS = 10.0


def score_candidate(
    candidate_skills: list[str],
    required_skills: list[str],
    candidate_experience: float | None,
    min_experience_years: float | None,
) -> tuple[float, list[str], list[str]]:
    """Return ``(score, matched_skills, missing_skills)`` for one candidate.

    ``score`` is on a 0..100 scale: 70 points for skill coverage, 30 points
    for experience coverage. A job with no required skills scores the skill
    component as fully satisfied (the job imposes no skill constraint).
    """
    candidate_set = {skill.strip().lower() for skill in candidate_skills if skill}
    required_set = {skill.strip().lower() for skill in required_skills if skill}

    # Preserve the canonical casing of the job requirement when reporting
    # matched/missing skills, so the server can persist readable labels.
    canonical = {skill.strip().lower(): skill.strip() for skill in required_skills if skill}

    if required_set:
        matched = sorted(canonical[key] for key in candidate_set & required_set)
        missing = sorted(canonical[key] for key in required_set - candidate_set)
        skill_ratio = len(candidate_set & required_set) / len(required_set)
    else:
        matched = []
        missing = []
        skill_ratio = 1.0

    skill_score = SKILL_WEIGHT * skill_ratio

    if min_experience_years and min_experience_years > 0:
        if candidate_experience is None:
            experience_ratio = 0.0
        else:
            experience_ratio = min(
                1.0, max(0.0, candidate_experience / min_experience_years)
            )
    else:
        experience_ratio = 1.0

    experience_score = EXPERIENCE_WEIGHT * experience_ratio

    total = round(min(100.0, skill_score + experience_score), 2)

    return total, matched, missing


def rank(scored: list[tuple[str, float]], limit: int = 5) -> list[dict]:
    """Rank scored candidates, highest score first.

    Ties are broken deterministically by ``external_id`` so the same artifact
    always produces the same ordering.
    """
    ordered = sorted(scored, key=lambda item: (-item[1], item[0]))[:limit]

    return [
        {"external_id": external_id, "rank": index + 1, "score": score}
        for index, (external_id, score) in enumerate(ordered)
    ]
