# Chat Markdown Renderer Stage Check

Date: 2026-11-03

## Environment

- Stage URL: `http://localhost:8015` (the local SIMA stage supplied for this check)
- Page: `/chat`
- Browser: Playwright 1.64.1, Chromium headless
- The chat completion endpoint was mocked in the browser so this check validates the rendered UI without sending a real chat request.

## Command

```sh
cd tests/e2e
BASE_URL=http://localhost:8015 ./node_modules/.bin/playwright test tests/chat-markdown-rendering.spec.ts --reporter=line
```

## Result

Passed: 3 tests.

- The page returned HTTP 200 and rendered a mocked assistant message with a heading, bold text, and a list.
- DOMPurify removed a `javascript:` link target, script element, iframe, and event-handler attribute from untrusted Markdown.
- Blocking the `marked` CDN script caused the renderer to display escaped plain text.
- Blocking the DOMPurify CDN script caused the renderer to display escaped plain text.

This verifies the supplied local stage only; it is not a check against the public `sima.adlr.ir` host.
