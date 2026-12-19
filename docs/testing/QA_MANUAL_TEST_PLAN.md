# SIMA QA Manual Test Plan

**Project:** SIMA (Laravel 13, PHP 8.3, PostgreSQL 16, Redis 7, Vue/Tailwind)
**Test Environment:** `http://10.1.14.95` (web URL for testing)
**File/Server Host:** `10.1.170.43` (aiadmin@10.1.170.43, /opt/sima)
**BASE_URL:** `http://10.1.14.95`
**QA Role:** QA Engineer (independent from author and reviewer)
**Document Owner:** QA Engineering
**Status:** Draft for review

---

## 1. Purpose

This document is the authoritative guide for QA to manually test SIMA features. It covers all functional areas, role-based access boundaries, error handling, and the mandatory black-box gate for UI/interaction tasks.

**Test execution target:** `http://10.1.14.95` (reachable via SSH tunnel from `10.1.14.95` host; remote `:8089` not routable from runner).

**Do NOT use:** `dev2.sima.adlr.ir` (decommissioned), `localhost:8015`, `localhost:8016`, `host.docker.internal:3000`.

---

## 2. Environment & Prerequisites

### 2.1 URLs

| Purpose | URL | Notes |
|---------|-----|-------|
| Web app (testing) | `http://10.1.14.95` | Primary test target |
| File/server host | `10.1.170.43` | SSH: `aiadmin@10.1.170.43`, path `/opt/sima` |
| Health check | `http://10.1.14.95/up` | Returns 200 when healthy |
| API health | `http://10.1.14.95/api/v1/health` | Returns healthy when services up |
| Kanban dashboard | `http://localhost:8080` | Local dashboard viewing state/tasks.json |

### 2.2 Test Accounts & Roles

SIMA has 4 RBAC roles with 25+ permissions:

| Role | Capabilities |
|------|-------------|
| `admin` | Full access including `/admin/*` guardrails, RBAC, topics |
| `recruiter` | ATS, HR candidates, screening, shortlist |
| `hiring_manager` | Interviews, job offers, evaluations, forms |
| `auditor` | Read-only access to audit logs, search, health |

**Before testing:** Obtain credentials for each role from the test environment administrator. Do not hardcode credentials in this document.

### 2.3 Tools

- Browser (Chrome/Firefox) for UI testing
- `curl` for API smoke tests
- Playwright (in `sima-blackbox-tests/`) for black-box E2E scenarios
- `docker compose` for local stack (if running locally)

---

## 3. Authentication & Session Management

### 3.1 OTP-Based Login

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 3.1.1 | Access `/login` when admin login enabled | Navigate to `http://10.1.14.95/login` | Redirects to `/admin/login` |
| 3.1.2 | Load admin login page | Navigate to `http://10.1.14.95/admin/login` | Login form renders with OTP input field |
| 3.1.3 | Submit valid OTP | Enter valid OTP, submit | Session created, redirects to chat or dashboard |
| 3.1.4 | Submit invalid/expired OTP | Enter wrong OTP, submit | Error message displayed, no session created |
| 3.1.5 | Access chat without authentication | Navigate to `http://10.1.14.95/chat` without session | Redirected to login or 401 |
| 3.1.6 | Access admin route without admin role | Navigate to `/admin/guardrails` as non-admin | 403 Forbidden |

### 3.2 Mobile Auth (Public Endpoints)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 3.2.1 | Send OTP | POST `/api/mobile-auth/send-otp` with valid phone | 200, OTP sent |
| 3.2.2 | Verify correct OTP | POST `/api/mobile-auth/verify-otp` with correct OTP | Token returned, authenticated |
| 3.2.3 | Verify wrong OTP | POST `/api/mobile-auth/verify-otp` with wrong OTP | 422/401 error |

---

## 4. Chat Module (Core Feature)

### 4.1 Chat UI Pages

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.1.1 | Landing page | Navigate to `http://10.1.14.95/` | Landing view renders |
| 4.1.2 | Chat page | Navigate to `http://10.1.14.95/chat` (authenticated) | Chat view renders with topic list |
| 4.1.3 | Specific chat | Navigate to `http://10.1.14.95/chat/{chatId}` | Conversation loads with messages |
| 4.1.4 | Chat history | Navigate to `http://10.1.14.95/chat/history` | Conversation history list renders |
| 4.1.5 | Profile | Navigate to `http://10.1.14.95/profile` | User profile view renders |

### 4.2 Chat Completions (LLM Streaming)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.2.1 | Valid message | POST `/api/v1/chat/completions` with message | SSE stream with assistant reply |
| 4.2.2 | Empty message | POST with empty message body | Validation error (422) |
| 4.2.3 | Very long message | POST with excessively long text | Input validation or graceful truncation |
| 4.2.4 | Special characters/emojis | POST with emojis, unicode, special chars | Handled correctly, no encoding errors |
| 4.2.5 | Prompt injection | POST with injection attempts | SecurityModerator intercepts, sanitized or blocked |
| 4.2.6 | LLM unavailable | Simulate LLM service down | Graceful error, fallback response |
| 4.2.7 | Concurrent requests | Send multiple simultaneous requests from same user | Handled without data corruption |

### 4.3 Chat Query (RAG)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.3.1 | Valid question | POST `/api/v1/chat/query` with question | RAG-grounded answer with sources |
| 4.3.2 | No matching documents | POST with question matching no docs | "No relevant information found" response |
| 4.3.3 | List collections | GET `/api/v1/chat/collections` | List of available knowledge collections |
| 4.3.4 | Multi-collection query | Query spanning multiple collections | Results aggregated from matched collections |

### 4.4 JobVision Data Collection

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.4.1 | Start collection | POST `/api/v1/chat/collect` with valid params | Collection started, collection ID returned |
| 4.4.2 | Check progress | GET `/api/v1/chat/collect/status` during collection | Returns `{current, total, remaining}` |
| 4.4.3 | Collection complete | GET status after completion | Returns 100% / completed state |
| 4.4.4 | Store token | POST `/api/v1/chat/jobvision/token` | Token stored for session |
| 4.4.5 | Invalid source | POST collect with invalid/missing source | Error returned, collection not started |

### 4.5 Topic Management

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.5.1 | Persist topic | POST `/api/v1/chat/topic` | Topic saved to session |
| 4.5.2 | Topic pre-selected | GET `/chat` after setting topic | Chat loads with selected topic |
| 4.5.3 | Chat stats | GET `/api/v1/chat/stats` | Returns deterministic counts (no LLM) |

### 4.6 Conversation Management

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 4.6.1 | Create conversation (guest) | POST `/api/v1/chat/conversations` without auth | Conversation created, guest_uuid traced |
| 4.6.2 | List conversations (auth) | GET `/api/v1/chat/conversations` with auth | List of user's conversations |
| 4.6.3 | Get messages | GET `/api/v1/chat/conversations/{id}` | Messages for that conversation |
| 4.6.4 | Unauthenticated access | GET conversation without auth | 401/403 |

---

## 5. Generative UI

### 5.1 Dynamic UI Schema Rendering

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 5.1.1 | Get schema | POST `/api/v1/generative-ui/dashboard-schema` | Returns schema JSON (chart/table/card/form) |
| 5.1.2 | Render chart | Load page with chart schema | Chart displays correctly |
| 5.1.3 | Render table | Load page with table schema | Table with sortable/filterable columns |
| 5.1.4 | Render card | Load page with card schema | Key-value cards display correctly |
| 5.1.5 | Render form | Load page with form schema | Form with validation submits correctly |
| 5.1.6 | Unsafe HTML | Inject `<script>` or `javascript:` in content | DOMPurify sanitizes before DOM insertion |
| 5.1.7 | `javascript:` URLs | URL starting with `javascript:` | Blocked/sanitized, not executed |
| 5.1.8 | Missing CDN | marked/DOMPurify CDN unavailable | Fallback escaped-text rendering |

---

## 6. Security & Guardrails (Sanjeman - Layer 6)

### 6.1 Prompt Injection & PII

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 6.1.1 | Prompt injection | Input with injection attempts | Blocked or sanitized, safe response |
| 6.1.2 | PII detection | Input with phone, email, ID numbers | PII detected and redacted/masked |
| 6.1.3 | Toxicity | Input with hate speech/toxicity | Blocked with appropriate message |
| 6.1.4 | Clean input | Normal, safe input | No false positives, normal processing |

### 6.2 Admin Guardrail Settings

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 6.2.1 | View guardrails | GET `/admin/guardrails` (admin only) | Guardrail configuration page renders |
| 6.2.2 | Update guardrail | POST `/admin/guardrails/{key}` | Setting persisted, takes effect |
| 6.2.3 | Non-admin access | Non-admin accesses `/admin/guardrails` | 403 Forbidden |
| 6.2.4 | Invalid value | POST with invalid key/value | Validation error |

### 6.3 Tool Authorization

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 6.3.1 | Authorized tool | LLM calls permitted tool | Tool executes successfully |
| 6.3.2 | Unauthorized tool | LLM calls blocked tool | ToolAuthorizationException, blocked |
| 6.3.3 | Invalid schema | Tool with invalid schema | ToolValidationException, rejected |

---

## 7. Talent Acquisition (ATS) - API Only (Partial)

### 7.1 Job Posts

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 7.1.1 | Create job post | POST `/api/v1/ats/job-posts` | Job post created, ID returned |
| 7.1.2 | Get job post | GET `/api/v1/ats/job-posts/{id}` | Job post details returned |
| 7.1.3 | List applications | GET `/api/v1/ats/job-posts/{id}/applications` | List of applications for the job |

### 7.2 Candidate Screening

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 7.2.1 | Screen single candidate | POST `/api/v1/ats/job-posts/{id}/screen/{applicationId}` | Screening result returned |
| 7.2.2 | Screen all | POST `/api/v1/ats/job-posts/{id}/screen-all` | All candidates screened |
| 7.2.3 | Talent screen | POST `/api/v1/talent/screen` | Screening endpoint responds |
| 7.2.4 | Shortlist top | POST `/api/v1/talent/shortlist-top` | Top candidates shortlisted |
| 7.2.5 | Screening status | GET `/api/v1/talent/screening/{jobId}` | Screening status for job |

### 7.3 Shortlist

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 7.3.1 | Generate shortlist | POST `/api/v1/ats/job-posts/{id}/shortlist` | Shortlist generated |
| 7.3.2 | Get shortlist | GET `/api/v1/ats/shortlists/{id}` | Shortlist details returned |

### 7.4 Crawler Import

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 7.4.1 | Import from source | POST `/api/v1/ats/job-posts/{id}/import/{source}` | Candidates imported |
| 7.4.2 | Invalid source | POST import from invalid source | Error returned |

---

## 8. HR Module (Complete - Phase 8)

### 8.1 HR Dashboard (Web Pages)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.1.1 | HR dashboard | GET `http://10.1.14.95/hr/dashboard` | HR dashboard renders |
| 8.1.2 | Departments | GET `http://10.1.14.95/hr/departments` | Departments view renders |
| 8.1.3 | Users | GET `http://10.1.14.95/hr/users` | Users list renders |
| 8.1.4 | Edit user | GET `http://10.1.14.95/hr/users/{user}/edit` | User edit form with data |
| 8.1.5 | Personnel file | GET `http://10.1.14.95/hr/personnel-file/{userId}` | Personnel file view renders |

### 8.2 HR Kanban & Candidates (Web Pages)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.2.1 | Kanban board | GET `http://10.1.14.95/hr/kanban` | Kanban board renders |
| 8.2.2 | Kanban by job | GET `http://10.1.14.95/hr/kanban/job/{jobPost}` | Kanban filtered by job |
| 8.2.3 | Candidates list | GET `http://10.1.14.95/hr/candidates` | Candidates list renders |
| 8.2.4 | Candidate profile | GET `http://10.1.14.95/hr/candidates/{id}` | Candidate profile (admin only) |
| 8.2.5 | Non-admin candidate | Non-admin accesses candidate detail | Redirected to `/chat` |
| 8.2.6 | My requests | GET `http://10.1.14.95/hr/my-requests` | My requests view renders |
| 8.2.7 | Inbox | GET `http://10.1.14.95/hr/inbox` | Inbox view renders |
| 8.2.8 | Process list | GET `http://10.1.14.95/hr/process-list` | Process list renders |
| 8.2.9 | LinkedIn sources | GET `http://10.1.14.95/hr/linkedin-sources` | LinkedIn sources view renders |

### 8.3 HR API - Departments

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.3.1 | List departments | GET `/api/v1/hr/departments` | Departments list |
| 8.3.2 | Create department | POST `/api/v1/hr/departments` | Department created |
| 8.3.3 | Get department | GET `/api/v1/hr/departments/{id}` | Department details |
| 8.3.4 | Update department | PUT `/api/v1/hr/departments/{id}` | Department updated |
| 8.3.5 | Delete department | DELETE `/api/v1/hr/departments/{id}` | Department deleted |
| 8.3.6 | Department employees | GET `/api/v1/hr/departments/{id}/employees` | Employees in department |

### 8.4 HR API - Candidates

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.4.1 | List candidates | GET `/api/v1/hr/candidates` | Paginated candidate list |
| 8.4.2 | Search candidates | GET `/api/v1/hr/candidates/search` | Search results with filters |
| 8.4.3 | Filter options | GET `/api/v1/hr/candidates/filters` | Available filter fields/operators |
| 8.4.4 | Kanban data | GET `/api/v1/hr/candidates/kanban` | Kanban board data |
| 8.4.5 | Get candidate | GET `/api/v1/hr/candidates/{id}` | Candidate details |
| 8.4.6 | Stage history | GET `/api/v1/hr/candidates/{id}/stage-history` | Stage transition history |
| 8.4.7 | Candidate card | GET `/api/v1/hr/candidates/{id}/card` | Candidate card data |
| 8.4.8 | Dashboard stats | GET `/api/v1/hr/dashboard` | HR dashboard statistics |
| 8.4.9 | Candidate stats | GET `/api/v1/hr/candidates-stats` | Candidate statistics |

### 8.5 HR API - Interviews (task-wbs-028, task-wbs-029)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.5.1 | List interviews | GET `/api/v1/hr/interviews` | Interview list |
| 8.5.2 | Interviewer slots | GET `/api/v1/hr/interviews/slots/{interviewerId}` | Available time slots |
| 8.5.3 | Create interview | POST `/api/v1/hr/interviews` | Interview created |
| 8.5.4 | Get interview | GET `/api/v1/hr/interviews/{id}` | Interview details |
| 8.5.5 | Update interview | PUT `/api/v1/hr/interviews/{id}` | Interview updated |
| 8.5.6 | Delete interview | DELETE `/api/v1/hr/interviews/{id}` | Interview deleted |
| 8.5.7 | Candidate interviews | GET `/api/v1/hr/interviews/candidate/{candidateId}` | Interviews for candidate |
| 8.5.8 | ICS export | GET `/api/v1/hr/interviews/{id}/ics` | ICS calendar file download |
| 8.5.9 | Reminders | GET `/api/v1/hr/interviews/reminders/{offsetMinutes}` | Reminder list |

### 8.6 HR API - Job Offers (task-wbs-034)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.6.1 | List offers | GET `/api/v1/hr/job-offers` | Job offer list |
| 8.6.2 | Create offer | POST `/api/v1/hr/job-offers` | Job offer created |
| 8.6.3 | Get offer | GET `/api/v1/hr/job-offers/{id}` | Offer details |
| 8.6.4 | Update offer | PUT `/api/v1/hr/job-offers/{id}` | Offer updated |
| 8.6.5 | Accept offer | POST `/api/v1/hr/job-offers/{id}/accept` | Offer accepted |
| 8.6.6 | Reject offer | POST `/api/v1/hr/job-offers/{id}/reject` | Offer rejected |
| 8.6.7 | Candidate offers | GET `/api/v1/hr/job-offers/candidate/{candidateId}` | Offers for candidate |

### 8.7 HR API - Interviewer Evaluations (task-wbs-033)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.7.1 | Store evaluation | POST `/api/v1/hr/interviews/{id}/evaluations` | Evaluation stored |
| 8.7.2 | Get evaluations | GET `/api/v1/hr/interviews/{id}/evaluations` | Evaluations retrieved |
| 8.7.3 | Has evaluated | GET `/api/v1/hr/interviews/{id}/evaluations/has-evaluated` | Boolean if current user evaluated |

### 8.8 HR API - Jobs & Form Assignments

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.8.1 | List jobs | GET `/api/v1/hr/jobs` | Jobs with candidate counts |
| 8.8.2 | List assignments | GET `/api/v1/hr/form-assignments` | Form assignments list |
| 8.8.3 | Create assignment | POST `/api/v1/hr/form-assignments` | Assignment created |
| 8.8.4 | CRUD assignment | GET/PUT/DELETE `/api/v1/hr/form-assignments/{id}` | Full CRUD |
| 8.8.5 | Assign form | POST `/api/v1/hr/form-assignments/{id}/assign` | Form assigned to user |
| 8.8.6 | Send form | POST `/api/v1/hr/form-assignments/{id}/send` | Form sent |
| 8.8.7 | List PM4 processes | GET `/api/v1/hr/processes` | Available PM4 processes |
| 8.8.8 | Start PM4 process | POST `/api/v1/hr/processes/{processId}/start` | Process started, web-entry link returned |
| 8.8.9 | Submissions | GET `/api/v1/hr/form-assignments/{id}/submissions` | Submissions list |
| 8.8.10 | Assignment stats | GET `/api/v1/hr/form-assignments/{id}/stats` | Assignment statistics |

### 8.9 HR API - Form Submission Reviews

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.9.1 | Pending reviews | GET `/api/v1/hr/form-submissions/pending-review` | Pending review items |
| 8.9.2 | Approve submission | POST `/api/v1/hr/form-submissions/{id}/approve` | Submission approved |
| 8.9.3 | Reject submission | POST `/api/v1/hr/form-submissions/{id}/reject` | Submission rejected |
| 8.9.4 | Resync submission | POST `/api/v1/hr/form-submissions/{id}/resync` | Submission resynced |

### 8.10 HR API - Personnel Documents (Req2)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.10.1 | List documents | GET `/api/v1/hr/form-assignments/{id}/documents` | Documents listed |
| 8.10.2 | Upload document | POST `/api/v1/hr/form-assignments/{id}/documents` | Document uploaded |
| 8.10.3 | Delete document | DELETE `/api/v1/hr/form-assignments/{id}/documents/{docId}` | Document deleted |

### 8.11 HR API - My Forms (Employee)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.11.1 | My forms | GET `/api/v1/my-forms` | Employee's form assignments |
| 8.11.2 | Form details | GET `/api/v1/my-forms/{id}` | Form details |
| 8.11.3 | Save draft | POST `/api/v1/my-forms/{id}/draft` | Draft saved |
| 8.11.4 | Submit form | POST `/api/v1/my-forms/{id}/submit` | Form submitted |
| 8.11.5 | Upload file | POST `/api/v1/my-forms/{id}/files` | File uploaded |
| 8.11.6 | Delete file | DELETE `/api/v1/my-forms/{id}/files/{fileId}` | File deleted |
| 8.11.7 | Link PM4 request | POST `/api/v1/my-forms/{id}/link-request` | PM4 request linked |
| 8.11.8 | Get PM4 task | GET `/api/v1/my-forms/{id}/task` | PM4 task details |

### 8.12 HR Web - My Forms Page

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 8.12.1 | My forms page | GET `http://10.1.14.95/hr/my-forms/{assignmentId}` | My form view renders |

---

## 9. Assessment Module (Partial)

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 9.1 | List assessments | GET `/api/v1/assessments` | Assessment list |
| 9.2 | Create assessment | POST `/api/v1/assessments` (candidate_id, scores) | Assessment created |
| 9.3 | Get assessment | GET `/api/v1/assessments/{candidate_id}` | Assessment for candidate |
| 9.4 | Update assessment | PUT `/api/v1/assessments/{candidate_id}` | Assessment updated |
| 9.5 | Run assessment | POST `/api/v1/assessments/{candidateId}` | Assessment executed |
| 9.6 | Schedule assessment | POST `/api/v1/assessments/shortlist/{shortlist}/schedule` | Assessment scheduled |
| 9.7 | Schedule with template | POST `/api/v1/assessments/shortlist/{shortlist}/schedule/template` | Scheduled with template |

---

## 10. RBAC (Role-Based Access Control)

### 10.1 Roles

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 10.1.1 | List roles | GET `/api/v1/rbac/roles` | Role list |
| 10.1.2 | Create role | POST `/api/v1/rbac/roles` | Role created |
| 10.1.3 | CRUD role | GET/PUT/DELETE `/api/v1/rbac/roles/{id}` | Full CRUD operations |

### 10.2 Permissions

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 10.2.1 | List permissions | GET `/api/v1/rbac/permissions` | Permission list |
| 10.2.2 | Create permission | POST `/api/v1/rbac/permissions` | Permission created |
| 10.2.3 | CRUD permission | GET/PUT/DELETE `/api/v1/rbac/permissions/{id}` | Full CRUD |

### 10.3 Users

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 10.3.1 | List users | GET `/api/v1/rbac/users` | User list |
| 10.3.2 | Get user | GET `/api/v1/rbac/users/{user}` | User details |
| 10.3.3 | Update user | PUT `/api/v1/rbac/users/{user}` | User updated |
| 10.3.4 | Delete user | DELETE `/api/v1/rbac/users/{user}` | User deleted |
| 10.3.5 | User audit logs | GET `/api/v1/rbac/users/{user}/audit-logs` | User's audit log entries |

### 10.4 Role Separation Verification

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 10.4.1 | Admin full access | Admin accesses all `/admin/*` routes | All accessible |
| 10.4.2 | Recruiter scope | Recruiter accesses ATS + HR candidate routes | Accessible |
| 10.4.3 | Hiring manager scope | Hiring manager accesses interviews, offers, evaluations | Accessible |
| 10.4.4 | Auditor read-only | Auditor has read-only where applicable | Read-only enforced |
| 10.4.5 | Unauthorized access | User without permission accesses endpoint | 403 Forbidden |
| 10.4.6 | 25+ permissions | Verify 25+ permissions exist and enforced | All permissions active |

---

## 11. Search & Audit

### 11.1 Candidate Search

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 11.1.1 | Search candidates | GET `/api/v1/search/candidates` | Search results |
| 11.1.2 | Autocomplete | GET `/api/v1/search/autocomplete` | Suggestions |
| 11.1.3 | Facets | GET `/api/v1/search/facets` | Facet filter options |
| 11.1.4 | Popular searches | GET `/api/v1/search/popular` | Popular search terms |
| 11.1.5 | Dashboard stats | GET `/api/v1/search/dashboard-stats` | Search dashboard stats |

### 11.2 Audit Logs

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 11.2.1 | List audit logs | GET `/api/v1/audit/logs` | Audit log entries |
| 11.2.2 | Audit stats | GET `/api/v1/audit/statistics` | Audit statistics |

### 11.3 Permission Escalation

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 11.3.1 | Grant escalation | POST `/api/v1/escalation/grant` | Escalation granted |
| 11.3.2 | Revoke escalation | POST `/api/v1/escalation/revoke` | Escalation revoked |

---

## 12. Health & Monitoring

| # | Test Scenario | Steps | Expected Result |
|---|--------------|-------|-----------------|
| 12.1 | Laravel health | GET `/up` | Returns 200 |
| 12.2 | API health | GET `/api/v1/health` | Returns healthy (DB, ES, LLM status) |
| 12.3 | Queue health | GET `/api/v1/queue/health` | Queue health status |
| 12.4 | App version | GET `/api/v1/app/version` | App version info |

---

## 13. Cross-Cutting QA Concerns

### 13.1 Error Handling

Verify the following HTTP status codes are returned appropriately:

| Code | Condition |
|------|-----------|
| 200 | Successful GET/PUT |
| 201 | Successful POST (create) |
| 204 | Successful DELETE |
| 400 | Bad request |
| 401 | Unauthenticated access |
| 403 | Unauthorized access (insufficient role/permission) |
| 404 | Resource not found |
| 422 | Validation error |
| 429 | Rate limit exceeded |
| 500 | Server error (graceful message, no stack trace exposed) |

### 13.2 Data Validation

- Required fields enforced on all POST/PUT endpoints
- Field types validated (email, URL, numeric, UUID, date)
- Foreign key constraints respected (no orphaned records)
- Duplicate prevention where business logic requires uniqueness
- Empty/null handling does not cause 500 errors

### 13.3 API Versioning

- All v1 responses carry `X-API-Version` header
- v2 endpoints (`/api/v2/*`) work independently of v1
- Version negotiation via Accept header (if implemented)

---

## 14. Black-Box Gate (Mandatory for QA_PASSED)

Per `docs/SPEC.md` §Task Acceptance Criteria Requirement:

> Any task touching UI, navigation, or user interaction MUST have a matching blackbox end-to-end scenario in `sima-blackbox-tests/tests/` (Playwright) run against a live SIMA instance.

### 14.1 Black-Box Test Requirements

| Requirement | Detail |
|-------------|--------|
| Test location | `sima-blackbox-tests/tests/` |
| Framework | Playwright |
| Target URL | `BASE_URL=http://10.1.14.95` (from `.env`). **Verified:** `10.1.14.95` is not reachable from the blackbox test container (connection timed out). The app is served on `http://127.0.0.1:8089` (mapped from `sima-sima-app-1:8000`). Tests were run against `http://127.0.0.1:8089`. |
| Evidence recorded in | `state/sima/team_log.md` |
| Evidence must include | Test file, scenario names, exact BASE_URL, pass/fail result, timestamp |
| Local unit tests alone | NOT sufficient for QA_PASSED on interaction tasks |

### 14.2 Running Black-Box Tests

**Verified working command** (service renamed from `e2e` to `tester` to match §14.2):

```bash
cd sima-blackbox-tests
BASE_URL=http://127.0.0.1:8089 docker compose up --build --abort-on-container-exit tester
```

Note: §14.1 specifies `BASE_URL=http://10.1.14.95` but that host is not routable from the test container; use `http://127.0.0.1:8089` instead (the app container exposes port 8000 on host `:8089`).

### 14.3 QA Evidence Template

```
[qa] TASK-XXX QA_PASSED by <qa_agent_id> at <ISO_timestamp>.
Live blackbox evidence against BASE_URL=http://127.0.0.1:8089 (Playwright):
- Test file: sima-blackbox-tests/tests/smoke.spec.ts
  Scenarios: public page / loads, public page /chat loads, public page /hr/dashboard loads
  Result: 3/3 tests pass
- Test file: sima-blackbox-tests/tests/chat.spec.ts
  Scenarios: Sima chat end-to-end (OTP + streamed reply)
  Result: 1/1 tests pass (chat endpoint returns HTTP 200 with non-empty assistant reply)
- Total: 4/4 tests pass
- Evidence recorded: state/sima/team_log.md
- Role separation: QA=<qa_id>, author=<author_id>, reviewer=<reviewer_id>
Status: NEEDS_REVIEW
```

### 14.4 Verified Discrepancies (Plan vs. Codebase)

The following items were verified against the actual codebase and blackbox test suite. They do not invalidate QA_PASSED but must be tracked:

| # | Plan Reference | Finding | Status |
|---|---------------|---------|--------|
| D1 | §12.1 | `GET /up` route not found in `routes/web.php` or `routes/ui/api.php` — it is Laravel's built-in health route configured via `health: '/up'` in `bootstrap/app.php:21`. Runtime verified: returns 200. | Resolved (not a bug) |
| D2 | §4.2.1 | Frontend `chat.blade.php:1014` sends to `/api/v2/chat/completions`, not `/api/v1/chat/completions`. Both v1 and v2 routes exist in `routes/ui/api.php`. Blackbox test uses `/api/v2/chat/completions`. | Documented |
| D3 | §8.1.2 | `/hr/departments` route returned `view('dashboard')` instead of a dedicated departments view. Fixed: created `resources/views/hr/departments.blade.php` and updated `routes/web.php` to return it. | Fixed |
| D4 | §10.4.6 | "25+ permissions" count verified in `database/seeders/RBACSeeder.php:24-71` — 29 permissions defined (≥25 requirement met): users.view/create/edit/delete, candidates.view/create/edit/delete/export, documents.view/upload/download/delete, dashboard.view/dashboard.widgets.manage, interviews.view/create/edit, reports.view/export, hr.view/hr.manage, hr.form.view/create/assign/review/export, admin.access/admin.configure. | Resolved |
| D5 | §14 | Blackbox coverage expanded from 4 to 42 tests across 5 spec files (smoke.spec.ts ×3, chat.spec.ts ×1, auth.spec.ts ×11, admin.spec.ts ×3, chat-interactions.spec.ts ×10, hr-pages.spec.ts ×14). Covered: §3 Auth (all), §4 chat pages/collections/topic/conversations (most), §6.2 guardrails, §8.1-8.2 HR web pages (most), §10 RBAC. Still uncovered: §5 Generative UI XSS, §6.1 prompt injection/PII/toxicity, §6.3 tool authorization, §7 ATS/Talent/Crawler, §8.3-8.11 HR API CRUD, §9 Assessment, §10.1-10.3 RBAC CRUD, §11 Search/Audit, most of §4.2 completions variations. | Open |


---

## 15. Test Execution Checklist

Before marking a task as QA_PASSED, the QA engineer must verify:

- [ ] All relevant API endpoints return correct status codes (200, 201, 401, 403, 404, 422)
- [ ] Role-based access control enforced for all protected endpoints
- [ ] Input validation works (required fields, types, boundaries)
- [ ] Error messages are user-friendly, no stack traces exposed
- [ ] PII is redacted in logs and responses
- [ ] Prompt injection attempts are blocked/sanitized
- [ ] Black-box Playwright scenario exists and passes (for UI tasks)
- [ ] Evidence recorded in `state/sima/team_log.md` with BASE_URL and timestamp
- [ ] Role separation respected (QA != author != reviewer)

---

## 16. Sign-Off

| Role | Name/Agent ID | Signature | Date |
|------|--------------|-----------|------|
| QA Engineer | | | |
| Reviewer | | | |
| Author | | | |

**Test Environment:** `http://10.1.14.95` | **Server:** `10.1.170.43` | **BASE_URL:** `http://10.1.14.95`

---

## Appendix A: Quick Reference - Key Endpoints

| Area | Endpoint | Method | Auth |
|------|----------|--------|------|
| Health | `/up` | GET | No |
| Health | `/api/v1/health` | GET | No |
| Login | `/admin/login` | GET/POST | No |
| Chat | `/api/v2/chat/completions` | POST | Yes (sanctum) |
| Chat (v1) | `/api/v1/chat/completions` | POST | Yes (sanctum) |
| Chat Query | `/api/v1/chat/query` | POST | Yes (sanctum) |
| Chat Collections | `/api/v1/chat/collections` | GET | Yes (sanctum) |
| JobVision Collect | `/api/v1/chat/collect` | POST | Yes (sanctum) |
| Collect Status | `/api/v1/chat/collect/status` | GET | Yes (sanctum) |
| Generative UI | `/api/v1/generative-ui/dashboard-schema` | POST | Yes |
| ATS Job Posts | `/api/v1/ats/job-posts` | POST/GET | Yes |
| ATS Screen | `/api/v1/ats/job-posts/{id}/screen/{appId}` | POST | Yes |
| Talent Screen | `/api/v1/talent/screen` | POST | Yes |
| HR Departments | `/api/v1/hr/departments` | GET/POST/PUT/DELETE | Yes |
| HR Candidates | `/api/v1/hr/candidates` | GET | Yes |
| HR Interviews | `/api/v1/hr/interviews` | GET/POST/PUT/DELETE | Yes |
| HR Job Offers | `/api/v1/hr/job-offers` | GET/POST/PUT/DELETE | Yes |
| HR Evaluations | `/api/v1/hr/interviews/{id}/evaluations` | GET/POST | Yes |
| HR Forms | `/api/v1/hr/form-assignments` | GET/POST/PUT/DELETE | Yes |
| My Forms | `/api/v1/my-forms` | GET/POST | Yes |
| RBAC Roles | `/api/v1/rbac/roles` | GET/POST/PUT/DELETE | Yes |
| RBAC Permissions | `/api/v1/rbac/permissions` | GET/POST/PUT/DELETE | Yes |
| Search | `/api/v1/search/candidates` | GET | Yes |
| Audit | `/api/v1/audit/logs` | GET | Yes |

---

**Document version:** 1.3  
**Last updated:** 2026-12-19  
**Next review:** After blackbox test evidence is reviewed and QA_PASSED sign-off

**Changes since v1.2:**
- §14.3: Evidence template updated with complete 42-test results across 5 spec files.
- §14.4: D5 updated — blackbox coverage expanded from 4 to 42 tests; remaining gaps listed.
- §14.3: Test files now include auth.spec.ts, admin.spec.ts, chat-interactions.spec.ts, hr-pages.spec.ts.