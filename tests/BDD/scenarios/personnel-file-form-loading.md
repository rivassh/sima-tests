# BDD Test Scenario — Personnel File: Form Loading (`/sima/hr/personnel-file/{userId}`)

**Subject:** personnel-file form dropdown (`send link` feature) — error "خطا در بارگذاری فرم‌ها"

**Environment:** `http://10.1.14.95/sima` (sub-path `/sima`), HR area

**Preconditions:**
- QA has an HR/admin account able to log in via OTP (`/chat`).
- QA has a target employee user id (e.g. `2`) to open their personnel file.
- Server `.env` must have `HR_KANBAN_AUTH_BYPASS=true` set (gitignored — confirm with deployer).
- The page must be reachable at `/sima/hr/personnel-file/{userId}` (behind `ensureOtp` → OTP login).

**Scenario Outline: personnel-file page loads the active form-assignments dropdown without "error loading forms"**

```
Given I am logged in as an HR/admin user via OTP
And I navigate to /sima/hr/users
When I click "مشاهده پرونده" for an employee (opens /sima/hr/personnel-file/{userId})
Then the page title shows "ســـیــمـا — پرونده پرسنلی"
And the "ارسال لینک تکمیل فرم" section is visible
And the form dropdown ("انتخاب فرم...") is populated with active forms
And no "خطا در بارگذاری فرم‌ها" message appears in the dropdown
And the "ارسال لینک تکمیل" button is enabled after selecting a form
```

**Scenario: guest (unauthenticated) must not see a broken dropdown on the form-send section**

```
Given I am NOT logged in
When I open /sima/hr/personnel-file/2
Then I am redirected to /chat (OTP login)
```

**Scenario: sub-path prefixing — API calls resolve under `/sima`**

```
Given I am logged in as HR/admin
And APP_URL path is /sima
When I open /sima/hr/personnel-file/{userId}
Then browser fetch calls to /api/v1/hr/form-assignments?status=active&per_page=100
   are sent to /sima/api/v1/hr/form-assignments?status=active&per_page=100
   (not the root /api/v1/...)
   AND respond with HTTP 200
```

**Expected results (pass criteria):**
1. Page loads at `/sima/hr/personnel-file/{userId}` with no 404/500.
2. The dropdown contains at least one active form option (`title`) — not "فارم فعال یافت نشد" unless none exist.
3. No "خطا در بارگذاری فرم‌ها" text appears.
4. Selecting a form enables the "ارسال لینک تکمیل" button.
5. Network tab: `/sima/api/v1/hr/form-assignments` returns 200 JSON with `data` array (not 401/404/500).

**Failure indicators (bug reproduced):**
- Dropdown shows "خطا در بارگذاری فرم‌ها" → API returned non-OK (likely 401/404).
- Dropdown stays empty / placeholder "فارم فعال یافت نشد" → `data` array empty.
- Console/network shows 401 on `/api/v1/hr/form-assignments` → `HR_KANBAN_AUTH_BYPASS` not enabled or guest.
- Console/network shows 404 on `/api/v1/hr/form-assignments` → `/sima` prefix not applied (missing `window.SIMA_PREFIX` fetch wrapper).

**Test data note:** ensure at least one `FormAssignment` with `status='active'` exists in the database for the dropdown to populate.
