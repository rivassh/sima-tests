# 1st rule

* follow and respect @airules

---

## TODO List — SIMA Project

### 🔴 Priority 1: Critical (Fix Immediately)

1. **Add missing route files** ✅ Done
   - Created `app/Http/routes/ai.php` with health check and chat endpoints
   - Created `app/Http/routes/hr.php` with HR management endpoints
   - Both auto-loaded via `bootstrap/app.php` `withRouting()` configuration

2. **Fix duplicated methods in `User.php`**
   - Remove custom `hasRole()` and `hasPermission()` methods (Spatie trait provides them)

3. **Fix artisan entry point**
   - Remove non-existent bootstrap includes (`session.php`, `controller.php`, `event.php`, etc.)
   - Keep only Laravel standard bootstraps

4. **Fix SSE Handler reference**
   - Update `SseStreamingController.php` to use correct path: `App\Services\AI\Streaming\SSEHandler`

---

### 🟠 Priority 2: High (Security & Stability)

5. **Implement Rate Limiting**
   - Add rate limiting middleware to all RBAC/HR endpoints
   - Configure per-endpoint limits in `app/Http/Kernel.php`

6. **Add Form Request Validation**
   - Create dedicated validation classes for `CandidatesController`
   - Replace manual array parameter handling with Form Requests

7. **Fix SearchServiceProvider Registration**
   - Register `SearchServiceProvider` in `bootstrap/providers.php`
   - Ensure Elasticsearch adapter is properly configured

8. **Create RBAC Seeder**
   - Create `database/seeders/RBACSeeder.php`
   - Seed initial roles: `admin`, `recruiter`, `hr_manager`, `viewer`
   - Seed base permissions for each role

---

### 🟡 Priority 3: Medium (Functionality)

9. **Implement Crawler Controllers**
   - Implement `JobVisionCrawler`, `JobinjaCrawler`, `LinkedinCrawler`
   - Connect to actual crawler APIs/services
   - Add error handling and retry logic

10. **Add API Response Standardization**
    - Create `ApiResponse` class with `success()`, `error()`, `paginate()` methods
    - Update all controllers to use standardized responses

11. **Add API Versioning**
    - Prefix all routes with `/api/v1/`
    - Create versioned route groups

12. **Create Health Check Endpoint**
    - Aggregate status of database, Elasticsearch, LLM adapter
    - Return 200/503 based on health

---

### 🟢 Priority 4: Low (Performance & Polish)

13. **Add Caching Layer**
    - Redis cache for frequently accessed data
    - Cache search results (TTL: 5-15 min)
    - Cache RBAC permissions/roles (TTL: 1 hour)
    - Cache HR organizational structure

14. **Optimize Database Queries**
    - Add eager loading in repositories (`with('notes')`)
    - Implement proper pagination at query level
    - Add database indexes for frequently filtered fields

15. **Add Laravel Events**
    - `CandidateStatusChanged`
    - `JobCrawled`
    - `PermissionUpdated`
    - `DepartmentReorganized`

16. **Add Queue Integration**
    - Horizon for queue monitoring
    - Queued email notifications
    - Queued crawler tasks
    - Queued search index updates

17. **Add API Documentation**
    - OpenAPI/Swagger spec
    - Document all endpoints with examples

18. **Add Security Headers**
    - X-Content-Type-Options: nosniff
    - X-Frame-Options: DENY
    - Content-Security-Policy
    - Add middleware in `app/Http/Middleware`

---

## Notes

- Start with Priority 1 issues to fix broken functionality
- Priority 2 items are critical for production readiness
- Priority 3 and 4 can be addressed incrementally
- Document each fix with tests before moving to next priority
