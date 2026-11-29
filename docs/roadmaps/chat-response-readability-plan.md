# Chat Readability + Theme Unification + Generative-UI Component Plan

> Status: **roadmap** — saved for later; not implemented. Execute in order A → G when ready (switch to an implementation-capable agent).

## Goal
1. Make assistant answers readable: short **summary** + collapsed **details** + collapsed **sources** (additive, backward-compatible).
2. Unify the UI on one design-token source (Tailwind `sima` + `Vazirmatn`) and apply a consistent readability/UX pass across the selected pages.
3. Ship **one generative-UI component as a real component** (Vue SFC on the theme) and a guide so the user can build the rest.

## Decisions (resolved)
- Answer split is **Hybrid**: model may return `summary`/`sections` via `final_answer`; server derives from `content` when absent.
- **Both clients** updated: Blade (`resources/views/chat.blade.php`) + static (`public/chat.html`).
- Persist `summary`/`sections` in `chat_messages.metadata` for reload fidelity.
- UI change = **consistent readability/UX pass** (no route/structure changes) across: chat-history, HR candidates & profile, HR personnel-file/inbox, dashboard/landing/shell.
- Token source of truth = **Tailwind `sima` palette + `Vazirmatn`**, brand = **sage `#315F44`** (logo-derived; see Part G). Core palette: text `#293E34`, muted `#62705C`, bg `#F7F9F6`, surface `#FFFFFF`, sidebar `#EFF3EC`, active-nav `#DFE8D8`, soft `#EAF1E3`, border `#DFE5D9`, input-border `#CBDAC0`, focus `#628047`.
- Generative UI hosting = **Vue SFC + mount helper + registry**; at least one concrete component (`GuiTable.vue`) on a base `GuiWidget.vue`.
- Generative UI is now **in scope** (was previously deferred).
- Theming: user-selectable **modes** (light/dark/mid/system); brand fixed sage. **Decorative accent presets** (avatar/highlight tints, not scores): sage `#E8EDDF`/`#596948`, sand `#F2E9DF`/`#8A6240`, blue `#E5EAF5`/`#526590`, lavender `#EDE6F4`/`#7B5A91`, teal `#E4EFEC`/`#426E64`, rose `#F3E7E9`/`#945766`. Persisted in `localStorage` (`sima-theme`) + synced to the authenticated user (`users.theme`).
- Figma (`figma/src/Recruiting.tsx`) adopted for **concepts/components only** (candidate card, evidence box, criteria/count, follow-up chips, compare bar/modal, modal a11y) — **no page-structure change**.
- Logos come from `mapsa_website_assets/` (see Part G); dark-mode logo variants are copies of these, placed by the user where Part G specifies.

## Contradiction to fix first (token source)
- `config/theme.php` + `resources/css/design-tokens.css.template` + `scripts/sima-design-tokens.php` are the intended token pipeline, but default brand is indigo `#4f46e5`.
- `tailwind.config.js` hardcodes `sima.*` (`#c0392b`, …) and does **not** read `theme.php`; Blade pages/Vue widgets use their own `:root` (`--brand #4f46e5`) and system font.
- Resolution: make `config/theme.php` the single source with brand `#315F44` (sage, logo-derived); have `tailwind.config.js` read `theme.php`; regenerate `design-tokens.css`; migrate all `:root` blocks and Vue widgets to `--sima-*` + `Vazirmatn`.

## Response schema (additive)
`data.choices[0].message` (non-stream) and `assistant_message` event `data` (stream) gain:
```json
{ "summary": "<short>", "sections": [ { "title": "عنوان اختیاری", "body": "<markdown>" } ] }
```
`content`, `content_format`, `sources`, `links`, `tool_calls` unchanged.

## Part A — Backend answer split
1. `config/chat.php`: add `response_split` (`enabled` env `CHAT_RESPONSE_SPLIT_ENABLED` default true, `summary_max_chars` 240, `details_title` `جزئیات بیشتر`, `sources_title` `منابع`); append `summary`,`sections` to `response_structure.optional_fields`.
2. `app/Modules/Chat/Tools/FinalAnswerTool.php`: add optional `summary` + `sections` to `definition()`; pass through `__invoke()`.
3. `app/Modules/Chat/Services/ChatQueryService.php`:
   - `deriveSummarySections()`, `applyResponseSplit()`, `assistantMessageData()`, `persistAssistant()` helpers.
   - Replace all 16 `history->persist(...)` sites (lines 299, 336, 778, 917, 991, 1047, 1102, 1169, 1536, 1888, 1985, 2027, 2513, 2649, 2893, 2991); pass model split only at 778 & 2513.
   - Non-stream: centralize in `formatResponse()` (line 3139) via new `?array $modelSplit`; capture from `$finalAnswerResult` (call at 830).
   - Stream: route the 7 `assistant_message` yields (1931, 1998, 2034, 2573, 2656, 2715, 3017) through `assistantMessageData()`.
   - Update `injectSystemPrompt` instruction to mention optional `summary`/`sections`.
4. No DB/migration (metadata is free-form JSON).

## Part B — Theme/token unification (prerequisite)
1. `config/theme.php`: set the logo-derived sage palette — `brand #315F44`, `brand_soft #EAF1E3`, `bg #F7F9F6`, `surface #FFFFFF`, `border #DFE5D9`, `text #293E34`, `muted #62705C`, `user #315F44`; keep success/warning/error; `radius`/`shadow` unchanged.
2. Tailwind v4 is CSS-first (`resources/css/app.css` only has `@import 'tailwindcss'`; `@tailwindcss/vite`). Confirm whether `tailwind.config.js` is actually loaded (via `@config`); if not, define `@theme` in `app.css` mapping `--color-sima-*` → `var(--sima-*)`. Either way, drive `sima.*` from `config/theme.php` (remove hardcoded hex); keep `fontFamily.sans = Vazirmatn`.
3. `design-tokens.css` is generated (gitignored) by `scripts/sima-design-tokens.php` (`npm run build` already runs it) but is **currently imported nowhere** — add `@import './design-tokens.css';` to `resources/css/app.css` (after `@import 'tailwindcss'`) so `--sima-*` exist at runtime.
4. Migrate every `:root` block in the selected Blade views (chat, chat-history, dashboard, landing, hr/*) to consume `--sima-*` (delete duplicated hex); replace `system-ui` font with `Vazirmatn`.
5. Migrate Vue widgets (`ChatTableWidget.vue`, `ChatCardWidget.vue`, new `GuiWidget.vue`) from `--brand/--surface/--border` to `--sima-*`.

## Part C — Readability/UX pass (selected pages)
Apply consistently (no structural/route change):
- chat-history: list rows → cleaner cards, consistent tokens, RTL, focus states.
- HR candidates & candidate-profile: dense tables → sticky header, zebra, right-aligned numbers, status badges, collapsible detail; cards for profile.
- HR personnel-file / inbox / my-requests / my-form: consistent form fields, section grouping, collapsible metadata.
- dashboard / landing / shell (`layouts/app.blade.php`, `partials/top-menu.blade.php`): consistent spacing/typography scale, token-based colors, accessible nav.
- Global: max line length, 2-level nesting cap, WCAG AA contrast, visible focus, `prefers-reduced-motion`.

## Part D — Generative-UI component + guide
1. Base: `resources/js/widgets/GuiWidget.vue` — props `{title, type, props, data}`; renders header (title + badge), collapsible body, slot; consumes `--sima-*`; RTL; ARIA.
2. First concrete: `resources/js/widgets/GuiTable.vue` — columns/rows, empty state, row click → `openCandidate`, built on `GuiWidget`.
3. Registry + mount: extend `resources/js/main.js` (runs on every page) to expose `window.SimaGui = { register(name, c), mount(el, name, props) }` (createApp per mount); register `GuiTable` (and existing `ChatTableWidget`/`ChatCardWidget`).
4. Wire into chat: in `chat.blade.php` `renderDynamicUiWidget` (line 2245), for `component==='table'` (and card) mount `SimaGui.mount(container,'GuiTable',{...})` instead of inline HTML; keep inline fallback when `window.SimaGui` absent or `CHAT_GENERATIVE_UI_ENABLED` off. Static `public/chat.html`: same helper if bundle present, else existing inline.
5. Guide (created by implementer): `docs/generative-ui-components.md` — how to add a component: create SFC on `GuiWidget`, use only `--sima-*` tokens, register in `main.js`, add a `render_dynamic_ui` component case, test; includes a copy-paste template.

## Part E — User-selectable theming (modes × accents)
1. Tokens: extend `resources/css/design-tokens.css.template` with a second attribute `data-sima-accent` (decorative tints: `sage` default, `sand`, `blue`, `lavender`, `teal`, `rose`) that override avatar/highlight tints only (brand stays `#315F44`); keep mode variants on `data-sima-theme` (`light` default, `dark`, `mid`). `system` resolves to light/dark via `prefers-color-scheme` (CSS media query on the token file, no JS needed after initial resolution). Define dark/mid overrides for bg/surface/border/text/muted (dark: bg `#0f172a`-style, surface `#1e293b`, border `#334155`, text `#f1f5f9`, muted `#94a3b8`; mid = a dim in-between).
2. FOUC guard: inline script in `layouts/app.blade.php` `<head>` (before `@vite`) reads `localStorage['sima-theme']`/`['sima-accent']` (or `system`) and sets `document.documentElement[data-sima-theme]`/`[data-sima-accent]` before paint.
3. Switcher UI: new shared partial `resources/views/partials/theme-switcher.blade.php` (mode select + accent swatches, RTL, ARIA) included in `partials/top-menu.blade.php` and the chat page header. JS sets the attributes + `localStorage` and (if authenticated) `PATCH`es the preference.
4. Persistence/sync: migration adding nullable `theme` (and `accent`) to `users`; add to `User::$fillable`; new endpoints `GET`/`PATCH /api/profile/theme` (auth:sanctum) returning/updating the preference. On login, server-provided preference seeds `localStorage` (client already listens to `storage` events in `App.vue`).
5. Static `public/chat.html`: add a minimal theme script that applies `data-sima-theme`/`data-sima-accent` from `localStorage` and a small switcher; its CSS vars map to the same tokens (or a small local palette) so it follows the selection.
6. Reuse existing `App.vue` theme ref (extend it to also handle `accent` + `mid` + `system`).

## Part F — Figma-derived concepts (no page-structure change)
Source: `figma/src/Recruiting.tsx` (React/Tailwind v4; concepts only).
1. Candidate card (HR candidates/profile + `GuiTable`/`GuiCard`): avatar initials with soft tint, role/company, meta row (city · years · source), skill chips, and an **evidence box** (“شاهد رزومه”). Reuse existing `ChatCardWidget` styling + `--sima-*`.
2. Evidence/criteria transparency: a “criteria active” card with live count (`aria-live`) and a “reason/evidence” banner — mirrors answer `summary` + `sources` count and the no-hallucination rule.
3. Follow-up chips after answers (e.g. “فقط افراد ساکن تهران +”) — small buttons under the answer.
4. Compare bar (sticky bottom) + compare modal table — reusable selection/compare pattern (candidates page).
5. Modal a11y standard: `role=dialog`, `aria-modal`, Esc close, Tab focus-trap, `autoFocus`; apply to all modals (candidate detail/compare).
6. Global a11y base: `:focus-visible` outline, `prefers-reduced-motion`, 44px (`min-h-12`) touch targets, RTL, Vazirmatn (already in Part B/C).
7. Decorative accent tints (above) are applied to avatars/highlights only and must never encode candidate scores/rankings (per the palette note).

## Part G — Logo & brand assets (from `mapsa_website_assets/`)
1. Copy into `public/` (so they are web-served): `favicon.ico`, `favicon-16x16.png`, `favicon-32x32.png`, `favicon-48x48.png`, `favicon-192x192.png`, `favicon-512x512.png`, `apple-touch-icon.png`, `manifest.webmanifest`, `logo-icon.png`, `logo-icon.webp`, `site-logo-256.png`.
2. Update `resources/views/layouts/app.blade.php` `<head>` icon/manifest links to the new `/favicon-*`, `/apple-touch-icon.png`, `/manifest.webmanifest` (replace the current `/images/brand/*` refs).
3. Replace brand marks with `logo-icon.png` (sidebar/header, ~40–48px) and `site-logo-256.png` (large/empty states): `resources/views/partials/top-menu.blade.php`, `resources/js/App.vue` sidebar, `resources/views/chat.blade.php` header, and `public/chat.html` header.
4. Dark-mode logo: the source PNGs are transparent with dark-green ink, so on dark surfaces they need a light variant. Implementer creates `public/images/brand/logo-icon-dark.png` (and `site-logo-256-dark.png`) by copying the originals and recoloring to white/light; reference via `<picture>` or `[data-sima-theme="dark"] .brand-logo { content: url(...) }`. Favicon set is mode-agnostic (no dark copy needed).
5. **Where you (user) replace files**: drop updated/created logos into `public/images/brand/` (dark variants) and overwrite the copied `public/favicon-*`/`logo-icon.*` if you want a different source; the code references above are the only places to update if filenames change.

## Failure modes / edge cases
- Empty content → existing 502 unchanged.
- Model omits split → server derives.
- Legacy clients ignore unknown fields → unaffected.
- Flag off (`CHAT_RESPONSE_SPLIT_ENABLED` / `CHAT_GENERATIVE_UI_ENABLED`) → today's behavior.
- Old rows without metadata → client shows full content (no collapse).
- `window.SimaGui` missing (bundle not loaded) → inline generative-UI fallback.
- Theme build not run → unresolved `__SIMA_THEME_*__` tokens; guard by documenting build step + fallback values.

## Validation
- Pest/PHPUnit: `formatResponse` has non-empty `summary` + array `sections`; each stream `assistant_message` includes both; flag-off unchanged; metadata persisted.
- Frontend: `npm run build` succeeds; `design-tokens.css` generated; no page references removed tokens.
- Manual: tool/no-tool/job turns in Blade + static; reload persistence; each selected page renders with `--sima-*` (sage `#315F44`) + Vazirmatn, RTL, keyboard accessible; `GuiTable` renders from a `render_dynamic_ui` table payload and row click opens candidate; theme switcher applies mode+decorative accent with no FOUC, persists across reload, and syncs for an authenticated user; candidate/evidence cards and compare modal meet the a11y standard (Esc, focus-trap, `aria-modal`), and `prefers-reduced-motion` is honored; logos load from `public/` and the dark variant swaps on dark mode.
- `vendor/bin/pint`; `./vendor/bin/phpstan` if configured; `php artisan migrate` for the theme column.

## Affected files
- Backend: `config/chat.php`, `config/theme.php`, `tailwind.config.js`, `app/Modules/Chat/Tools/FinalAnswerTool.php`, `app/Modules/Chat/Services/ChatQueryService.php`, `app/Modules/HR/Models/User.php`, new migration for `users.theme`/`users.accent`, theme-preference controller/routes.
- Frontend: `resources/css/app.css`, `resources/css/design-tokens.css.template`, `resources/js/main.js`, `resources/js/App.vue`, `resources/js/widgets/GuiWidget.vue` (new), `GuiTable.vue` (new), `ChatTableWidget.vue`, `ChatCardWidget.vue`, `resources/views/chat.blade.php`, `chat-history.blade.php`, `dashboard.blade.php`, `landing.blade.php`, `layouts/app.blade.php`, `partials/top-menu.blade.php`, `partials/theme-switcher.blade.php` (new), `hr/*.blade.php`, `public/chat.html`, and copied brand assets under `public/` + `public/images/brand/logo-icon-dark.png` (new).
- Docs: `docs/generative-ui-components.md` (new).
- Tests under `tests/`.

## Rollout
- Single PR (or stacked: A → B → C → D → E → F → G). Flags `CHAT_RESPONSE_SPLIT_ENABLED`, `CHAT_GENERATIVE_UI_ENABLED` for rollback. Answer split needs no migration; theming adds one (`users.theme`/`accent`). Run `npm run build` after theme/token changes, `php artisan migrate`, and copy the logo assets (Part G).

## Open questions
- None blocking. (Optional future: more generative components — card/form/chart — using the same base+guide; more accent presets.)