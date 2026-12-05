# v3.0 Screening Engine - Runbook

## Deployment

### Prerequisites
- Laravel 11+
- PHP 8.3+
- Composer dependencies installed
- Database migrations run

### Deploy Steps

1. **Pull latest code**
   ```bash
   git pull origin develop
   composer install --no-interaction --optimize-autoloader
   ```

2. **Run migrations** (if any new tables)
   ```bash
   php artisan migrate --force
   ```

3. **Clear caches**
   ```bash
   php artisan config:clear
   php artisan route:clear
   php artisan view:clear
   php artisan optimize:clear
   ```

4. **Verify routes registered**
   ```bash
   php artisan route:list --name=v3
   # Should show:
   # POST api/v1/v3/screening/verify
   # POST api/v1/v3/screening/screen
   # GET  api/v1/v3/screening/schema
   ```

5. **Run test suite**
   ```bash
   ./vendor/bin/phpunit tests/Unit/Screening/V3/ tests/Feature/Screening/V3/
   # All 104 tests must pass
   ```

### Configuration

Environment variables (optional overrides):
```env
SCREENING_MAX_DOSSIER_SIZE=1000000
SCREENING_MAX_CLAIMS=500
SCREENING_RATE_LIMIT=60
SCREENING_TIMEOUT=30
```

## Monitoring

### Key Metrics
- Verification request rate
- Average trust_score distribution
- Status distribution (APPROVED/REJECTED/NEEDS_MANUAL_AUDIT)
- Conflict detection rate
- API latency (p50, p95, p99)
- Error rate by type (400, 422, 429, 500)

### Logs to Monitor
- `screening:v3:verification` - Successful verifications
- `screening:v3:hedging_detected` - Defense-in-depth alerts
- `screening:v3:error` - Failed verifications (PII-redacted)
- `screening:v3:rate_limited` - Rate limit hits

### Health Checks
```bash
# Quick API health
curl -X POST https://api.example.com/api/v1/v3/screening/verify \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"raw_dossier":{"claims":[{"attribute":"test","value":"test","source":"https://example.com"}]},"target_entity":"health_check"}'
```

## Rollback Procedure

1. **Identify issue** (metrics alert, error spike, test failure)
2. **Revert code**
   ```bash
   git revert <commit-hash>
   # OR checkout previous tag
   git checkout v3.0.0-previous
   ```
3. **Redeploy**
   ```bash
   composer install --no-interaction
   php artisan migrate --force
   php artisan optimize:clear
   ```
4. **Verify** - Run test suite, check health endpoint
5. **Notify** - Update incident log

## Troubleshooting

### Common Issues

| Symptom | Cause | Resolution |
|---------|-------|------------|
| 422 Validation failed | Invalid payload structure | Check request against schema endpoint |
| 429 Rate limited | Too many requests per entity | Implement client-side backoff |
| 400 Security validation failed | Oversized dossier, invalid URL | Check input limits in SPEC |
| 500 Internal error | Engine exception | Check logs (PII-redacted) |
| Low trust_score | Insufficient tier-1/2 sources | Verify source quality |

### Debug Mode
Set `APP_DEBUG=true` for detailed error messages (development only).

## Contact

- **Owner**: Screening Engine Team
- **Slack**: #sima-screening
- **On-call**: Check PagerDuty rotation
