# SIMA v3.0 Deterministic Multi-Source Screening & Verification Engine

## Overview

The v3.0 Deterministic Multi-Source Screening & Verification Engine is a strict, auditable verification pipeline that processes multi-source candidate dossiers and produces verifiable, deterministic JSON output with zero extrapolation.

## Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                     VerificationEngine                          │
│  ┌──────────────┐ ┌──────────────┐ ┌──────────────┐            │
│  │FactIsolation │ │CrossValidation│ │ConflictResolution│        │
│  └──────────────┘ └──────────────┘ └──────────────┘            │
│         │                │                │                     │
│         └────────────────┼────────────────┘                     │
│                          ▼                                      │
│              ┌──────────────────────┐                          │
│              │      Scoring         │                          │
│              └──────────────────────┘                          │
│                          │                                      │
│                          ▼                                      │
│              ┌──────────────────────┐                          │
│              │  CuratedSnippet      │                          │
│              └──────────────────────┘                          │
└─────────────────────────────────────────────────────────────────┘
```

## Core Components

### 1. Source Authority Hierarchy (4 Tiers)

| Tier | Weight | Sources | Description |
|------|--------|---------|-------------|
| 1 | 1.0 | Official registries, government portals, corporate registries | Highest authority |
| 2 | 0.8 | LinkedIn, GitHub, technical documentation | Professional/technical |
| 3 | 0.4 | Social media, forums, blogs | Public/social |
| 4 | 0.1 | Error pages, incomplete caches, spam | Noise (auto-filtered) |

### 2. Fact Isolation

Parses raw dossier into atomic claims:
- `attribute`: Field name (full_name, title, company, skills, experience_years, education_level)
- `value`: Claim value
- `source_ref`: Source URL
- `source_tier`: Authority tier (1-4)
- `authority_weight`: Weight (0.1-1.0)

### 3. Cross-Validation

Verification rules:
- **Tier-1 source**: Always verified
- **≥2 Independent Tier-2 sources**: Verified (different domains)
- **Tier-3 alone**: Not verified
- **Tier-4 only**: Discarded as noise

### 4. Conflict Resolution

- Higher weight wins
- Equal weight → Conflict recorded for manual audit
- Identity conflicts flagged as critical

### 5. Scoring & Status

```
trust_score = round(avg(authority_weights of verified_facts) * 100)

Status:
- APPROVED: trust_score > 75 AND no unresolved key conflicts
- REJECTED: trust_score < 40 OR critical identity conflict
- NEEDS_MANUAL_AUDIT: 40-75 OR equal-weight conflicts in key fields
```

Key fields: identity, full_name, company, title

### 6. Curated Knowledge Snippet

Fact-only summary from verified_facts, no hedging words.

Banned hedging words: probably, likely, possibly, may, might, could, appears, seems, suggests, indicates, presumably, allegedly, reportedly, supposedly

### 7. Hard Constraints (Non-Negotiable)

1. **Zero Extrapolation**: No facts outside input data
2. **Schema Invariance**: Exact 7 keys, no extras/missing
3. **Null Handling**: Keys present, null for missing values
4. **Pure JSON**: No markdown, no commentary

## API Contract

### POST /api/v1/v3/screening/verify

**Request:**
```json
{
  "raw_dossier": {
    "claims": [
      {
        "attribute": "full_name",
        "value": "John Doe",
        "source": "https://gov.registry/candidate/123"
      }
    ]
  },
  "target_entity": "candidate_123"
}
```

**Response (Strict JSON):**
```json
{
  "entity_id": "candidate_123",
  "trust_score": 85,
  "status": "APPROVED",
  "audit_summary": {
    "total_claims_found": 5,
    "verified_claims_count": 4,
    "conflicts_count": 0,
    "dominant_source": "tier_1_official_registry"
  },
  "verified_facts": [
    {
      "attribute": "full_name",
      "value": "John Doe",
      "authority_weight": 1.0,
      "supporting_sources": ["https://gov.registry/candidate/123"]
    }
  ],
  "conflicts_detected": [],
  "curated_knowledge_snippet": "John Doe is a Senior PHP Developer with 5 years experience."
}
```

### POST /api/v1/v3/screening/screen (SIMA-Compatible)

Backward-compatible endpoint accepting SIMA candidate payload.

### GET /api/v1/v3/screening/schema

Returns JSON schema for client-side validation.

## Data Models

### VerificationOutputDTO
- entity_id: string
- trust_score: int (0-100)
- status: enum[APPROVED, REJECTED, NEEDS_MANUAL_AUDIT]
- audit_summary: AuditSummaryDTO
- verified_facts: VerifiedFactDTO[]
- conflicts_detected: ConflictDetectedDTO[]
- curated_knowledge_snippet: string

## Security

- Input size limits enforced
- PII redaction in logs
- Rate limiting: 60 req/min per entity_id
- Processing timeout: 30 seconds
- Injection-safe parsing (control chars stripped, URL validation)
- Output hedging verification (defense in depth)

## Testing

- 104 tests, 340 assertions
- Unit tests for each component
- Integration tests for adapter and API
- Golden fixtures for schema validation
- Boundary tests for trust_score (0, 40, 75, 76, 100)
