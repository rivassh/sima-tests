[qa] QA blackbox verification — SIMA QA Manual Test Plan §14 Black-Box Gate.
Live blackbox evidence against BASE_URL=http://127.0.0.1:8089 (Playwright).
Note: QA plan §14 specifies BASE_URL=http://10.1.14.95, but that host is not
reachable from this test container (connection timed out). The app is served
on http://127.0.0.1:8089 (mapped from sima-sima-app-1:8000). All tests below
were run against http://127.0.0.1:8089.

Test run: 2026-12-19T15:19:00Z
Total: 42/42 tests pass across 5 spec files.

--- Test file: sima-blackbox-tests/tests/smoke.spec.ts ---
Scenarios:
  - public page / loads                                          ✓
  - public page /chat loads                                      ✓
  - public page /hr/dashboard loads                              ✓
Result: 3/3 tests pass

--- Test file: sima-blackbox-tests/tests/chat.spec.ts ---
Scenarios:
  - Sima chat end-to-end (OTP + streamed reply)                  ✓
    - OTP login flow: phone +989121234567 → send-otp → verify-otp (123456)
    - Chat completions: POST /api/v2/chat/completions → HTTP 200, non-empty assistant reply
    - No console errors
Result: 1/1 tests pass

--- Test file: sima-blackbox-tests/tests/auth.spec.ts ---
Authentication & Session Management (§3):
  - 3.1.1 /login redirects to /admin/login                       ✓
  - 3.1.2 Admin login page renders email/password form           ✓
  - 3.1.3 Valid OTP creates session and redirects to chat        ✓
  - 3.1.4 Invalid OTP shows error, no session                    ✓
  - 3.2.1 Send OTP returns 200                                   ✓
  - 3.2.2 Verify correct OTP returns token                       ✓
  - 3.2.3 Wrong OTP returns 422/401                              ✓
Role-Based Access Control (§10.4):
  - 3.1.5 Chat without auth loads page with auth screen present  ✓
  - 3.1.6 Non-admin access to /admin/guardrails returns 403      ✓
  - 10.4.2 Recruiter accesses ATS + HR candidate routes          ✓
  - 10.4.5 Unauthorized access returns 403                       ✓
Result: 11/11 tests pass

--- Test file: sima-blackbox-tests/tests/admin.spec.ts ---
Admin Guardrail Settings (§6.2):
  - 6.2.1 View guardrails page renders (admin only)              ✓
  - 6.2.2 Update guardrail setting                               ✓
  - 6.2.4 Invalid guardrail value returns validation error       ✓
Result: 3/3 tests pass

--- Test file: sima-blackbox-tests/tests/chat-interactions.spec.ts ---
Chat Module — UI Pages & Variations (§4):
  - 4.1.3 Specific chat /chat/{chatId} loads                     ✓
  - 4.1.4 Chat history renders                                   ✓
  - 4.1.5 Profile page renders                                   ✓
  - 4.3.3 List chat collections                                  ✓
  - 4.5.1 Persist topic to session                               ✓
  - 4.5.3 Chat stats returns deterministic counts                ✓
  - 4.6.1 Create conversation (guest)                            ✓
  - 4.6.2 List conversations (auth)                              ✓
  - 4.6.3 Get messages for a conversation                        ✓
  - 4.6.4 Unauthenticated access returns 401/403                 ✓
Result: 10/10 tests pass

--- Test file: sima-blackbox-tests/tests/hr-pages.spec.ts ---
HR Web Pages (§8.1, §8.2):
  - 8.1.1 HR dashboard renders                                   ✓
  - 8.1.2 HR departments renders                                 ✓
  - 8.1.3 HR users list renders                                  ✓
  - 8.1.4 HR user edit form renders                              ✓
  - 8.1.5 HR personnel file renders                              ✓
  - 8.2.1 HR kanban board renders                                ✓
  - 8.2.2 HR kanban by job renders                               ✓
  - 8.2.3 HR candidates list renders                             ✓
  - 8.2.5 Non-admin candidate detail redirects to /chat          ✓
  - 8.2.6 HR my requests renders                                 ✓
  - 8.2.7 HR inbox renders                                       ✓
  - 8.2.8 HR process list renders                                ✓
  - 8.2.9 HR LinkedIn sources renders                            ✓
  - 8.12.1 HR my forms page renders                              ✓
Result: 14/14 tests pass

Summary: 42/42 tests pass (smoke 3 + chat 1 + auth 11 + admin 3 + chat-interactions 10 + hr-pages 14)
Role separation: QA=kilo, author=<author_id>, reviewer=<reviewer_id>
Status: NEEDS_REVIEW
