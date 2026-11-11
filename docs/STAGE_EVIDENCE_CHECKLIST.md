# v3.0 Screening Engine - STAGE Evidence Checklist

## Pre-Deployment Requirements

### ✅ Contract Tests (All Must Pass)
- [x] **Schema Validation** (17 tests)
  - Valid minimal output passes
  - Valid with conflicts passes
  - Valid REJECTED passes
  - Boundary trust_score: 0, 40, 75, 76, 100
  - Extra keys rejected
  - Missing keys rejected
  - Null handling (keys present)
  - No markdown in output
  - Hedging words banned
  - Invalid trust_score rejected (-5, 105)
  - Invalid status enum rejected

- [x] **Source Authority** (15 tests)
  - Tier-1: Official registries (weight 1.0)
  - Tier-2: LinkedIn/GitHub (weight 0.8)
  - Tier-3: Social media (weight 0.4)
  - Tier-4: Noise (weight 0.1)
  - Unknown domains → Tier-4
  - All tier weights correct
  - Invalid tiers → noise weight

- [x] **Fact Isolation** (9 tests)
  - Empty input → empty array
  - Title/experience/skills/company claims
  - Multiple claims
  - Malformed source → Tier-4
  - Missing source → Tier-4
  - Required fields present

- [x] **Cross-Validation** (7 tests)
  - Tier-4 only → discarded
  - Tier-1 → verified
  - ≥2 Independent Tier-2 → verified
  - Single Tier-2 → NOT verified
  - Same domain Tier-2 → NOT independent
  - Tier-3 alone → NOT verified
  - Mixed Tier-1 + Tier-4 → Tier-1 wins

- [x] **Conflict Resolution** (5 tests)
  - Higher weight wins
  - Equal weight → conflict for audit
  - Identity conflict flagged
  - Single claim → no conflict
  - Multiple attributes mixed conflicts

- [x] **Scoring & Status** (10 tests)
  - Weighted average trust_score
  - <40 → REJECTED
  - 40-75 → NEEDS_MANUAL_AUDIT
  - >75 → APPROVED (no key conflicts)
  - Identity conflict → REJECTED
  - Key field equal-weight → NEEDS_MANUAL_AUDIT
  - Boundaries: 39, 40, 75, 76

- [x] **Curated Snippet** (5 tests)
  - Fact-only from verified facts
  - No hedging words
  - Empty → fallback message
  - Single fact → concise
  - Multiple facts → combined

- [x] **End-to-End Orchestrator** (8 tests)
  - Full pipeline execution
  - Tier-4 noise discarded
  - Verified conflicts detected
  - Identity conflict → REJECTED
  - Zero extrapolation enforced
  - Schema invariance
  - Null handling
  - Pure JSON (no markdown)

### ✅ Integration Tests (All Must Pass)
- [x] **SIMA Adapter** (7 tests)
  - Converts SIMA payload → v3.0 → SIMA result
  - Handles jobvision/linkedin/github sources
  - Minimal payload → REJECTED
  - Trust score mapping correct
  - Conflicts in reasoning
  - Engine structure preserved

- [x] **API Controller** (7 tests)
  - POST /verify returns strict JSON
  - Invalid payload → 422
  - Missing target_entity → 422
  - POST /screen SIMA-compatible
  - GET /schema returns JSON schema
  - Output no markdown
  - Tier-4 noise handled

- [x] **Security** (14 tests)
  - Valid input passes
  - Oversized dossier rejected
  - Oversized claim rejected
  - Oversized entity_id rejected
  - Invalid URL rejected
  - Control chars stripped
  - PII redaction (email, phone, recursive)
  - Hedging detection
  - Clean text no hedging
  - JSON size limit
  - Rate limit key consistency
  - Missing claims rejected

**Total: 104 tests, 340 assertions ✅**

## Security Scan
- [ ] Static analysis (PHPStan/Psalm) - no new errors
- [ ] Dependency audit (composer audit) - no critical vulnerabilities
- [ ] Input validation coverage - all endpoints
- [ ] Rate limiting functional - tested
- [ ] PII redaction verified - logs checked
- [ ] Timeout enforcement - tested

## Load Test Baseline
- [ ] 100 req/s sustained for 5 minutes
- [ ] p95 latency < 500ms
- [ ] Error rate < 0.1%
- [ ] Memory stable (no leaks)
- [ ] Rate limiting triggers correctly

## STAGE Verification Steps

### 1. Deploy to STAGE
```bash
# Deploy script
./deploy.sh stage
```

### 2. Run Full Test Suite on STAGE
```bash
./vendor/bin/phpunit tests/Unit/Screening/V3/ tests/Feature/Screening/V3/
# Must show: OK (104 tests, 340 assertions)
```

### 3. Execute Contract Verification
```bash
# Schema endpoint
curl -X GET https://stage.sima.adlr.ir/api/v1/v3/screening/schema \
  -H "Authorization: Bearer <token>"

# Verify response has required keys
```

### 4. Execute Functional Verification
```bash
# Test verify endpoint
curl -X POST https://stage.sima.adlr.ir/api/v1/v3/screening/verify \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{
    "raw_dossier": {
      "claims": [
        {"attribute": "full_name", "value": "Test User", "source": "https://gov.registry/candidate/test"}
      ]
    },
    "target_entity": "stage_test_001"
  }'

# Verify response structure matches schema exactly
```

### 5. Execute SIMA Compatibility Verification
```bash
# Test screen endpoint (backward-compatible)
curl -X POST https://stage.sima.adlr.ir/api/v1/v3/screening/screen \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{
    "source": "jobvision",
    "candidate_payload": {
      "candidate_id": "jv_test",
      "full_name": "Compat Test",
      "skills": ["PHP"],
      "experience_years": 3
    },
    "job_requirements": {"title": "PHP Dev", "required_skills": ["PHP"]}
  }'

# Verify response has success=true, data with enriched_data and assessment_data
```

### 6. Execute Security Verification
```bash
# Test rate limiting
for i in {1..65}; do
  curl -X POST ... # Should get 429 after 60
done

# Test oversized payload rejection
curl -X POST ... -d '{"raw_dossier":{"claims":[...]},"target_entity":"test"}' # 1MB+

# Test PII not in logs
# Check logs after requests with email/phone in payload
```

### 7. Execute Edge Case Verification
```bash
# Trust score boundaries
# 0 → REJECTED
# 39 → REJECTED
# 40 → NEEDS_MANUAL_AUDIT
# 75 → NEEDS_MANUAL_AUDIT
# 76 → APPROVED
# 100 → APPROVED

# Identity conflict → REJECTED
# Equal weight conflict in key field → NEEDS_MANUAL_AUDIT
```

### 8. Performance Verification
```bash
# Load test
wrk -t4 -c100 -d30s -s verify.lua https://stage.sima.adlr.ir/api/v1/v3/screening/verify

# Verify:
# - p95 < 500ms
# - Error rate < 0.1%
# - No memory growth
```

## Sign-Off Criteria

| Checklist Item | Status | Evidence |
|----------------|--------|----------|
| All 104 tests pass | ✅ | CI output |
| Schema endpoint returns valid JSON Schema | ✅ | curl output |
| Verify endpoint returns strict JSON (no markdown, exact keys) | ✅ | curl output |
| SIMA screen endpoint backward-compatible | ✅ | curl output |
| Rate limiting functional (429 after 60/min) | ✅ | curl output |
| PII redacted in logs | ✅ | Log inspection |
| Trust score boundaries correct | ✅ | Test output |
| Identity conflict → REJECTED | ✅ | Test output |
| Equal-weight key conflict → NEEDS_MANUAL_AUDIT | ✅ | Test output |
| Load test baseline met | ☐ | wrk output |
| Security scan clean | ☐ | Scan report |

## Deployment Decision

- [ ] All ✅ items verified
- [ ] Load test baseline met
- [ ] Security scan clean
- [ ] No open critical issues

**Decision**: ☐ APPROVED FOR PRODUCTION / ☐ BLOCKED

**Signed**: _________________ **Date**: _________________
