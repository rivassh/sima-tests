# Generative UI Roadmap

## Current State

Generative UI exists in two layers:

- **Backend schema endpoint** — `GenerativeUISchemaController::dashboardSchema()` at `POST /api/v1/generative-ui/dashboard-schema` (`app/Http/Controllers/GenerativeUI/GenerativeUISchemaController.php`), wired in `routes/ui/api.php:58`. Allows widget types: `chart`, `table`, `card`, `form`, `chat_card`, `chat_table`, `chat_form`.
- **Chat tool** — `RenderDynamicUiTool` (`render_dynamic_ui`, `app/Modules/Chat/Tools/RenderDynamicUiTool.php`) returns a self-contained JSON UI block the frontend can render directly. Labeled in `ProgressStatus::TOOL_LABELS` as `'آماده‌سازی نمای مربوط'`.
- **Frontend consumer** — `KanbanBoardView.vue` (`resources/js/views/KanbanBoardView.vue:474`) calls `dashboard-schema` on candidate search and filters the loaded board client-side.

## Known Gaps / Risks

- **UUID crash risk:** `RenderDynamicUiTool::resolveRows()` passes `candidate_id` values straight into `Candidate::whereIn('id', $ids)` without a UUID guard, mirroring the `ScreenCandidateTool` crash (`SQLSTATE[22P02]`) fixed in `ScreenCandidateTool`.
- **No argument validation:** `render_dynamic_ui` only requires `component` and `title`; `fields`/`data`/`component` values are not validated against the allowed widget type list.
- **Weak frontend error handling:** `KanbanBoardView.vue` swallows `dashboard-schema` failures with `console.debug` and offers no fallback UI.

## Planned Work

### Phase 1 — Harden existing Generative UI (defensive, no new features)

1. **UUID guard in `RenderDynamicUiTool::resolveRows()`**
   - Validate each `candidate_id` with `Str::isUuid()` before the `whereIn` query.
   - Skip or flag invalid ids instead of hitting PostgreSQL with bad values.
   - Return `['success' => false, 'error' => ...]` envelope consistent with other tools.

2. **Validate `render_dynamic_ui` arguments**
   - Restrict `component` to the allowed widget type list from `GenerativeUISchemaController::ALLOWED_WIDGET_TYPES`.
   - Require `fields` for `form`/`chat_form`; require `data`/`columns` for `table`/`chat_table`.
   - Return clear tool errors instead of proceeding with malformed payloads.

3. **Frontend fallback in `KanbanBoardView.vue`**
   - Show a graceful fallback (existing board table) when `dashboard-schema` fails or returns no widgets.
   - Surface a user-visible message instead of silent `console.debug`.

### Phase 2 — Connect screening results to Generative UI

4. **Render `screen_candidate` results as UI blocks**
   - After a successful `screen_candidate` tool call, emit a `chat_card` / `chat_table` block via `render_dynamic_ui` carrying scores, reasoning summary, and shortlisted flag.
   - Keep the existing text answer as well; the UI block is additive.

5. **Candidate detail drill-through**
   - Add a `profile_card` widget type linking candidate cards to `/hr/candidates/{id}` (existing server-rendered profile route).

### Phase 3 — Schema registry & dynamic configuration

6. **Widget config registry**
   - Move widget definitions out of the controller switch into a configurable registry (DB or config file) so new widget types can be added without code changes.
   - Allow per-topic or per-domain widget allowlists.

7. **Observability**
   - Log Generative UI schema requests and render events with trace IDs.
   - Track widget type usage and failure rates.

## Acceptance Criteria (Phase 1)

- `render_dynamic_ui` with invalid `candidate_id` in table `data` returns a tool error, no `SQLSTATE[22P02]`.
- `render_dynamic_ui` with disallowed `component` type returns a clear tool error.
- `dashboard-schema` endpoint failures in the frontend fall back to the existing board UI without crashing.
- Existing chat tool tests (`ToolCallingSpecTest`, `ScreenCandidateToolTest`) continue to pass.

---

*Related fix:* `ScreenCandidateTool` UUID validation — `.kilo/plans/1795267011508-fix-screen-candidate-uuid-validation-plan.md`

*Last Updated: 2026-11-21*
