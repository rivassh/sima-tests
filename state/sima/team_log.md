[qa] QA blackbox verification — SIMA QA Manual Test Plan §14 Black-Box Gate.
Live blackbox evidence against BASE_URL=http://127.0.0.1:8089 (Playwright).
Note: QA plan §14 specifies BASE_URL=http://10.1.14.95, but that host is not
reachable from this test container (connection timed out). The app is served
on http://127.0.0.1:8089 (mapped from sima-sima-app-1:8000). All tests below
were run against http://127.0.0.1:8089.

- Test file: sima-blackbox-tests/tests/smoke.spec.ts
  Scenarios: public page / loads, public page /chat loads, public page /hr/dashboard loads
  Result: 3/3 tests pass
- Test file: sima-blackbox-tests/tests/chat.spec.ts
  Scenarios: Sima chat end-to-end (OTP + streamed reply)
  Result: 1/1 tests pass
    - OTP login flow: phone +989121234567 → send-otp → OTP step → verify-otp (123456) → auth screen hidden
    - Chat completions: POST /api/v2/chat/completions returns HTTP 200 with non-empty assistant reply
    - No console errors
- Total: 4/4 tests pass

Timestamp: 2026-12-19T14:16:51Z
Role separation: QA=kilo, author=<author_id>, reviewer=<reviewer_id>
Status: NEEDS_REVIEW
