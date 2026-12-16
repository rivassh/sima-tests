# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Security
- **Widget/link dangerous URL schemes rejected (task-wbs-071).** `CanonicalUiSchema::validate()` now rejects `javascript:`, `data:`, and `vbscript:` schemes (control/whitespace-stripped, fail-closed) in `props.action` ([CanonicalUiSchema.php:81](app/Modules/Chat/Contracts/CanonicalUiSchema.php:81)) and `actions[].target` ([CanonicalUiSchema.php:115](app/Modules/Chat/Contracts/CanonicalUiSchema.php:115)), so `BaseWidget::render()` (e.g. `FormWidget`) throws instead of emitting a script-bearing action. The frontend `renderLinksBlock()` in [chat.blade.php:2306](resources/views/chat.blade.php:2306) applies the same scheme guard and percent-encodes `"` before interpolating into `href="…"`, falling back to plain text for dangerous schemes. Root cause: tool/LLM-controlled widget/link URLs were never scheme-checked and `escapeHtml` does not escape quotes. Covered by [WidgetUrlSecurityTest.php](tests/Unit/Chat/WidgetUrlSecurityTest.php).
- **Audit log endpoints require authentication (task-wbs-071).** `GET /api/v1/audit/logs` and `/stats` were in a bare route group returning 200 to guests; they now sit behind `ApiAuthMiddleware` like the neighbouring search/escalation groups ([api.php:154](routes/ui/api.php:154)). Covered by [SecurityActionsFormsDataTest.php](tests/Feature/Security/SecurityActionsFormsDataTest.php).

### Changed
- **Design tokens unified; hardcoded hex removed from chat and dashboard views (task-wbs-012).** The two main Blade surfaces duplicated brand/surface colors as raw hex inside inline `<style>` blocks, so any palette change meant editing each view. Added a Tailwind v4 `@theme` token palette in [app.css](resources/css/app.css) (`--color-primary`, `--color-success`, `--color-danger`, `--color-border`, `--color-surface`, `--color-white`, and related shades), which also generates the matching `bg-*`/`text-*` utilities. [chat.blade.php](resources/views/chat.blade.php) and [dashboard.blade.php](resources/views/dashboard.blade.php) now reference `var(--color-*)` exclusively — including runtime `style.color` assignments and the previously missed 3-digit `#fff` — and the generated stylesheet is loaded by the layouts before the inline styles. [DesignTokensTest.php](tests/Unit/DesignTokensTest.php) asserts the token set exists and that neither view contains a 3–8 digit hex literal, so regressions fail in CI.
- **Dynamic auth-aware top menu.** `partials/top-menu.blade.php` now renders links conditionally on the server: authenticated users see Dashboard/Profile/Chat/Chat History; `hr.view`/`hr.manage` holders see the HR kanban link; `admin.access` holders see Guardrails and Chat Topics admin links; guests see only the chat link. Protected links carry `data-auth-required` and `data-permission` attributes; the inline script intercepts clicks on `[data-auth-required]` and redirects guests to `/chat` when no `sima_chat_token` exists in localStorage. Server-side gates remain authoritative. Files: [top-menu.blade.php](resources/views/partials/top-menu.blade.php), [TopMenuRenderingTest.php](tests/Feature/TopMenuRenderingTest.php).

### Fixed
- **`candidates` approved-fields allowlist bypassed for nested requirement keys (task-wbs-016).** `CandidatesTool::filterApprovedRequirements()` only ran inside `__invoke()`, after `ToolRegistry::validateArguments()`, so an LLM emitting unapproved keys inside `job_requirements[*]` (e.g. `email`, `phone`, `raw_profile`) was rejected by the schema's `additionalProperties: false` before the allowlist could strip them. `ToolRegistry::filterCandidatesArguments()` now sanitizes `job_requirements` with the same allowlist before validation, and `filterApprovedRequirements()` drops requirements left empty after stripping instead of emitting `{}` that would fail the required-`skill` rule. Files: [CandidatesTool.php:36](app/Modules/Chat/Tools/CandidatesTool.php:36), [ToolRegistry.php:268](app/Modules/Chat/Tools/ToolRegistry.php:268), [CandidatesToolApprovedFieldsTest.php](tests/Unit/Chat/CandidatesToolApprovedFieldsTest.php), [ToolCallingSpecTest.php](tests/Feature/ChatTools/ToolCallingSpecTest.php).
- **Structured response contract (task-wbs-010) hardening.** `StructuredResponse::validate()` now rejects non-string `sections[].items` entries, matching the JSON schema (`items` must be `string[]`) instead of passing e.g. `[123]` ([StructuredResponse.php:94](app/Modules/Chat/Contracts/StructuredResponse.php:94)). `deriveSummary()` no longer strips every `-`/`*` character from the first line (which mangled `well-known` → `wellknown` and `2024-01-01` → `20240101`); it now strips only a leading list marker ([StructuredResponse.php:169](app/Modules/Chat/Contracts/StructuredResponse.php:169)). Caller-supplied `sections` are normalized to the canonical `{title, content, items}` shape promised by the contract ([StructuredResponse.php:185](app/Modules/Chat/Contracts/StructuredResponse.php:185)). Added contract tests for item typing, hyphen preservation, section normalization, and schema-file parity ([StructuredResponseContractTest.php:71](tests/Unit/Chat/StructuredResponseContractTest.php:71)).
- **Spurious 404s for `/js/vendor/purify.min.js.map` in Telescope.** When browser DevTools is open it automatically requests the source map referenced by the trailing `//# sourceMappingURL=purify.min.js.map` comment in the vendored `purify.min.js`; the `.map` file is not shipped, so each chat page load logged a 404 that cluttered Telescope. Root cause: vendored minified DOMPurify references a source map that is intentionally absent. Added `js/vendor/*.map` to `ignore_paths` in [telescope.php](config/telescope.php:120) so these harmless DevTools-only requests are no longer recorded. No application, security, or performance impact.
- **`Tool 'candidates' validation failed` on slightly malformed LLM arguments.** Removed `job_requirements` from the schema's `required` list in `CandidatesTool::definition()` so an omitted requirement matrix no longer fails validation (the tool treats it as `[]`). Added candidates-only unknown-key filtering in `ToolRegistry::call()` ([ToolRegistry.php:201](app/Modules/Chat/Tools/ToolRegistry.php:201), [filterCandidatesArguments()](app/Modules/Chat/Tools/ToolRegistry.php:268)) that strips undeclared top-level arguments before strict schema validation and logs a warning with the tool name and dropped keys, so LLM-emitted extras no longer cause `Tool 'candidates' validation failed`. Type coercion remains inside `CandidatesTool::__invoke()`; validation still rejects genuine type mismatches on declared keys. Validation-failure telemetry is already emitted per tool via the existing `chat.tool.execution` event (`validation_outcome`); no new telemetry infra added. Files: [CandidatesTool.php](app/Modules/Chat/Tools/CandidatesTool.php), [ToolRegistry.php](app/Modules/Chat/Tools/ToolRegistry.php).

### Added
- **Canonical base widgets (task-wbs-042).** The canonical types from task-wbs-040 (table/card/form/chart) and the shared manifest from task-wbs-041 had no widget implementations, so `render_dynamic_ui` payloads could only be assembled ad-hoc via `CanonicalUiSchema::build()`. Added `App\Modules\Chat\UI\Widgets`: [BaseWidget.php:33](app/Modules/Chat/UI/Widgets/BaseWidget.php:33) validates widget-level required props (title, non-empty keyed `fields` for table/form, non-empty `data.series` for chart, at least one child for layout), builds the canonical node, and re-validates the whole tree before returning it; concrete [CardWidget.php:5](app/Modules/Chat/UI/Widgets/CardWidget.php:5), [TableWidget.php:5](app/Modules/Chat/UI/Widgets/TableWidget.php:5), [FormWidget.php:5](app/Modules/Chat/UI/Widgets/FormWidget.php:5), [ChartWidget.php:7](app/Modules/Chat/UI/Widgets/ChartWidget.php:7), and [LayoutWidget.php:7](app/Modules/Chat/UI/Widgets/LayoutWidget.php:7) declare type + required props, and [BaseWidgetRegistry.php:16](app/Modules/Chat/UI/Widgets/BaseWidgetRegistry.php:16) maps exactly the canonical types to widgets, rejecting unknown types instead of falling back to card. `layout` was added to [CanonicalUiSchema.php:25](app/Modules/Chat/Contracts/CanonicalUiSchema.php:25) `TYPES` so composition nodes validate as themselves. HTML rendering/renderer caching (task-wbs-043) and domain composites (task-wbs-044) are unchanged/out of scope. Covered by [BaseWidgetsTest.php](tests/Unit/Chat/BaseWidgetsTest.php) (14 tests: registry↔TYPES parity, valid node per widget, missing title/fields/series/children rejection, invalid child rejection). Merged frontend rendering (cherry-picked from the competing ses_b9b94cfc implementation, operator-selected): `layout` case in the existing escaped `renderDynamicUiWidget` plus `--sima-*` design tokens in [chat.blade.php](resources/views/chat.blade.php) mapped to the shared `--color-*` palette (no hex literals in Blade, per task-wbs-012), covered by [GenerativeUiWidgetTest.php](tests/Unit/GenerativeUiWidgetTest.php); their duplicate JS renderer and the upstream-deleted `public/chat.html` were not carried over.

- **Structured response contract on streaming SSE (`assistant_message`).** task-wbs-011: every streaming final answer now carries a `structured` field (`summary`, `sections`, `sources`, `links`) built from the already-sanitized answer via `StructuredResponse`, matching the non-streaming `formatResponse()` payload; this includes the FAQ static stream (`streamStaticResponse()`), which previously emitted only `content`. The main chat UI consumes SSE, so without this the summary/sections contract never reached the client. Covered by `FinalAnswerToolStructuredTest` (tool payload), `ChatControllerStaticStreamTest` (FAQ stream), and new `structured` assertions in `ChatQueryServiceResponsePathTest` (non-streaming + both streaming paths). Files: [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php), [ChatController.php](app/Modules/Chat/Http/Controllers/ChatController.php), [FinalAnswerToolStructuredTest.php](tests/Unit/Chat/FinalAnswerToolStructuredTest.php), [ChatControllerStaticStreamTest.php](tests/Feature/ChatControllerStaticStreamTest.php), [ChatQueryServiceResponsePathTest.php](tests/Feature/ChatQueryServiceResponsePathTest.php).

- **Comprehensive BDD test scenarios for the chat bot.** Added `BDD_CHAT_TEST_SCENARIOS.md` with 24 manual test scenario groups covering authentication, completions, streaming, RAG query, collections, stats, JobVision collect/token, topic selection, conversation history, guardrails (PII/injection/toxicity), language detection, FAQ fallback, circuit breaker, cost budget, tool calling, RAG faithfulness, error handling, rate limiting, UI, data consistency, and end-to-end journeys. Added Gherkin feature files under `tests/Behavior-Driven-Development/` and 10 PHPUnit BDD test classes under `tests/Feature/BDD/` covering chat authentication, completions validation, guardrails, collections/stats, JobVision collect/token, conversation history, language/FAQ, error handling, and rate limiting. Files: [BDD_CHAT_TEST_SCENARIOS.md](BDD_CHAT_TEST_SCENARIOS.md), [tests/Behavior-Driven-Development/*.feature](tests/Behavior-Driven-Development/), [tests/Feature/BDD/ChatAuthenticationBddTest.php](tests/Feature/BDD/ChatAuthenticationBddTest.php), [tests/Feature/BDD/ChatCompletionsValidationBddTest.php](tests/Feature/BDD/ChatCompletionsValidationBddTest.php), [tests/Feature/BDD/ChatGuardrailsBddTest.php](tests/Feature/BDD/ChatGuardrailsBddTest.php), [tests/Feature/BDD/ChatCollectionsAndStatsBddTest.php](tests/Feature/BDD/ChatCollectionsAndStatsBddTest.php), [tests/Feature/BDD/ChatJobVisionBddTest.php](tests/Feature/BDD/ChatJobVisionBddTest.php), [tests/Feature/BDD/ChatConversationBddTest.php](tests/Feature/BDD/ChatConversationBddTest.php), [tests/Feature/BDD/ChatLanguageAndFaqBddTest.php](tests/Feature/BDD/ChatLanguageAndFaqBddTest.php), [tests/Feature/BDD/ChatErrorHandlingBddTest.php](tests/Feature/BDD/ChatErrorHandlingBddTest.php), [tests/Feature/BDD/ChatRateLimitingBddTest.php](tests/Feature/BDD/ChatRateLimitingBddTest.php).

- **Universal `final_answer` tool and per-topic tool scoping.** `FinalAnswerTool` implements `ToolInterface` via `ToolTrait` with domain=`general`, always exported in `tools.public`. `buildAllowedTools()` now returns `topic_tools ∪ public_tools` instead of `[]` when a topic allowlist is empty, so empty topics expose only `final_answer` (never the full registry). Non-empty topic allowlists still include `final_answer` alongside topic-scoped tools. The terminal `final_answer` tool result is used directly as the final answer (content, sources, links) in both streaming and non-streaming paths. Files: [FinalAnswerTool.php](app/Modules/Chat/Tools/FinalAnswerTool.php), [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php:146,960), [ChatServiceProvider.php](app/Providers/ChatServiceProvider.php), [chat.php](config/chat.php).

- **Debug verbose mode via `CHAT_DEBUG_VERBOSE`.** New config key `chat.debug.verbose` (default `false`, mapped via `filter_var(env('CHAT_DEBUG_VERBOSE', false), FILTER_VALIDATE_BOOLEAN)`). When enabled, model reasoning (`reasoning_content`, `thought`, `delta.reasoning_content`, embedded `<think>` blocks) is preserved under a `thinking` key instead of being stripped; a dedicated SSE `thinking` event is emitted in `completeWithToolsStreaming`; `raw_model_response` and `prompt_messages` are added to the trace; the chat Blade view surfaces a `thinking-detail` section and full raw prompt/response detail panels when verbose. Files: [MimoAdapterChatProvider.php](app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:171), [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php:1606), [chat.blade.php](resources/views/chat.blade.php).

- **Structured response validation.** `formatResponse()` now accepts optional `$sources` and `$links` params; `links` is emitted in response data. The system prompt includes a `{{response_structure}}` block instructing the model to call `final_answer` at end of tool-calling turns with optional `sources`/`links`. Files: [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php:2794), [PromptSeeder.php](database/seeders/PromptSeeder.php), [chat.php](config/chat.php).

- **Link rendering in chat UI.** External links (`https://` to a different origin) get `target="_blank rel="noopener noreferrer"` plus a Persian warning; internal links use generative UI navigation via `pushState` + `chat:navigate` event. Files: [chat.blade.php](resources/views/chat.blade.php).

- **Topic change re-renders empty-state title/subtitle/examples.** Selecting a different topic updates the empty-state heading, description, and example buttons from `TOPIC_LABELS`/`TOPIC_DESCRIPTIONS`/`TOPIC_EXAMPLES`. Files: [chat.blade.php](resources/views/chat.blade.php:984).

- **Tool allowlist unit tests.** `ChatAllowedToolsFallbackTest` now covers: empty topic allowlist exposes only `final_answer` (never `candidates`), `final_answer` is always in exported tools, non-empty topic allowlist still restricts topic-scoped tools while including `final_answer`. Files: [ChatAllowedToolsFallbackTest.php](tests/Unit/ChatAllowedToolsFallbackTest.php).

- **Response path feature tests.** `ChatQueryServiceResponsePathTest` adds: `formatResponse` includes `links` in response data; `completeWithTools` uses the terminal `final_answer` tool result directly (content, sources, links); streaming emits a `thinking` SSE event when `chat.debug.verbose` is on and does not when off. Files: [ChatQueryServiceResponsePathTest.php](tests/Feature/ChatQueryServiceResponsePathTest.php).

### Changed
- **Removed hardcoded domain-skill keywords from the deterministic intent fallback.** `IntentParser` still carried keyword patterns like `/مهندس\s+مکانیک/`, `/فشار\s+بالا/`, `/hpht/`, `/پایپینگ/`, `/high\s*pressure/` inside its `candidate_search` block. These were skill/entity matches (e.g. "mechanical engineer", "high pressure") masquerading as intent signals — retrieval (vector search over the relevant corpus) handles skills, and the LLM classifier handles intent. They existed only so the deterministic fallback returned `candidate_search` for specific test fixtures. `IntentParser::classify()` now returns the generic `chat` intent unconditionally (the fallback path used when the LLM classifier is disabled, returns unparseable output, is low-confidence, or returns an unknown intent); the `$patterns` property and all 14 keyword regexes are deleted. The constructor signature (`?DomainRegistry`, default `null`) and the `resolveCollection*` methods are kept for API stability. Tradeoff accepted: with `chat.classifier.enabled=false` or during an LLM outage, messages route as `chat` (base persona + RAG over the topic's default collection) instead of guessing a domain intent from keywords. Files: [IntentParser.php](app/Modules/Chat/Services/IntentParser.php), [LLMClassifierTest.php](tests/Unit/LLMClassifierTest.php).
- **Dynamic intent classifier prompt (no hardcoded intents/tools/collections/Persian keywords).** The classifier system prompt and intent→collection routing no longer hardcode topic-specific data. `LLMClassifier` now sources the intent list from `DomainRegistry`, the intent→collection mapping from `DomainProvider::intentMetadata()['collection']` (domain-owned intents) with a `config('chat.classifier.collections')` fallback (job-post intents), and the suggested-tool names from `ToolRegistry`, rendering `{{available_intents}}`/`{{available_collections}}`/`{{available_tools}}` into whichever prompt source is used (DB row or built-in default). `IntentParser` gained an optional `?DomainRegistry` constructor argument (defaults to `null`, keeping all existing `new IntentParser` no-arg instantiations working) so its collection mapping is equally dynamic. The seeded `classifier.intent` prompt is now a generic template with placeholders instead of hardcoded intent names, tool names, and Persian keywords, so adding a new `DomainProvider` (or a new job intent in config) requires no classifier code change and leaks no cross-topic data into the system prompt. Files: [LLMClassifier.php](app/Modules/Chat/Services/LLMClassifier.php), [IntentParser.php](app/Modules/Chat/Services/IntentParser.php), [DomainProviderInterface.php](app/Modules/Chat/Contracts/DomainProviderInterface.php), [TalentDomainProvider.php](app/Modules/Chat/Domains/Talent/TalentDomainProvider.php), [PromptSeeder.php](database/seeders/PromptSeeder.php), [ChatServiceProvider.php](app/Providers/ChatServiceProvider.php), [chat.php](config/chat.php).

### Fixed
- **No tools sent to the LLM and job content leaking into non-job topics (company-profile).** Two independent root causes surfaced when testing the `company-profile` topic via Telescope. (1) *No tools:* `TopicRegistry::all()`/`get()` read exclusively from the `topics` DB table when it exists, and the `company-profile` row had an empty `allowed_tools` column, so `buildAllowedTools()` (which intentionally treats an empty allowlist as "no tools") returned `[]` and the controller fell through to the tool-less `completeStream()` path. `normalizeRow()` now inherits any empty/missing DB column from `config/topics.php` for the same slug (config = defaults, DB = overrides), so `company-profile` regains `retrieve_context`/`vector_search`/`hybrid_search` while a deliberately tool-less topic like `security` (absent from config) keeps `[]`. (2) *Job content in the system prompt:* `injectSystemPrompt()` built the prompt from the classified **intent** only, so a job intent (e.g. `job_count`) pulled the `topic.job_count` "Job-statistics instructions" fragment into the prompt even when the user had selected the company topic. `injectSystemPrompt()` now takes `?string $topicSlug` and suppresses the intent-specific fragment via `intentBelongsToTopic()` whenever the intent's resolved collection is outside the selected topic's collection set (`chat` and unscoped callers keep legacy behavior). Additionally `PromptBuilder::formatContext()` no longer hardcodes "Tools available: candidates, screen_candidate" into the RAG context block, and the `classifier.intent` DB row was reseeded to the generic `{{available_intents}}` template (the previous hardcoded Persian-keyword/job-intent version survived because `config:clear` does not reseed). Files: [TopicRegistry.php](app/Modules/Chat/Services/TopicRegistry.php), [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php), [PromptBuilder.php](app/Modules/Chat/Services/PromptBuilder.php), [PromptSeeder.php](database/seeders/PromptSeeder.php).
- **`Tool 'candidates' is not authorized for the current context` on candidate search.** `ChatQueryService::buildAllowedTools()` read the allowlist only from the first enabled topic in the `topics` table; the deployed `engineering` row had `allowed_tools = ["retrieve_context","vector_search"]` (the column is nullable and was added after the row existed), so the derived allowlist excluded `candidates`. `TalentDomainProvider::suggestToolCall()` still suggested `candidates` for the `candidate_search` intent and the orchestrator called it directly, bypassing the `definitions()` filter, so `ToolRegistry::call()` rejected it at the domain-check step with a 403. The allowlist now falls back to the config definition for the same slug (then to the `recruitment` defaults) when a DB topic has no tools, and deterministic suggestions are only executed when the topic actually allows the tool — otherwise the turn degrades to a normal RAG answer instead of erroring. The `engineering` topic row was also backfilled with `hybrid_search`, `candidates`, `screen_candidate`, and `render_dynamic_ui`. Files: [ChatQueryService.php:105](app/Modules/Chat/Services/ChatQueryService.php), [ChatQueryService.php:227](app/Modules/Chat/Services/ChatQueryService.php), [ChatQueryService.php:1566](app/Modules/Chat/Services/ChatQueryService.php), [ChatAllowedToolsFallbackTest.php](tests/Unit/ChatAllowedToolsFallbackTest.php).
- **Incomplete Carbon object after cache unserialization in guardrail settings.** `GuardrailSettingsManager::get()` cached a `Carbon` instance under `updated_at`, which could be unserialized before the `Illuminate\Support\Carbon` class was loaded, raising "method on incomplete object". Now `updated_at` is stored as an ISO-8601 string (or null) in cache and returned as-is; `GuardrailSettingsController::index()` uses it directly. Files: [GuardrailSettingsManager.php](app/Modules/Chat/Services/GuardrailSettingsManager.php), [GuardrailSettingsController.php](app/Http/Controllers/Admin/GuardrailSettingsController.php).
- **`screen_candidate` crashes on placeholder `candidate_id` from the LLM.** `ScreenCandidateTool::__invoke()` passed `candidate_id` straight into `Candidate::find()`, so a model-emitted placeholder like `"UUID of the candidate"` reached PostgreSQL as `where "candidates"."id" = 'UUID of the candidate'` and raised `SQLSTATE[22P02]`, crashing the whole turn. `__invoke()` now validates `candidate_id` with `Str::isUuid()` and `job_requirements` as a non-empty list containing at least one entry with a non-empty `skill` before any Eloquent call, returning `['success' => false, 'error' => ...]` instead of querying. The tool description now states that `candidate_id` must be a real UUID from a prior `candidates` result (never a placeholder) and that the tool is for screening a concrete candidate, not for usage questions. Files: [ScreenCandidateTool.php](app/Modules/Chat/Tools/ScreenCandidateTool.php), [ScreenCandidateToolTest.php](tests/Unit/ChatTools/ScreenCandidateToolTest.php).

- **Chatbot responds in English instead of Persian.** `user_language` was set to the ISO code `'fa'` in `ChatQueryService::injectSystemPrompt()` and `PromptBuilder::buildSystemPrompt()`, so the rendered system prompt said "Respond in fa." — the `youse` model did not reliably map `fa` to Persian. Changed `user_language` to `'Persian'` so the prompt reads "Respond in Persian." Additionally, all topic prompts in `PromptSeeder::seedTopicPrompts()` were in English, pulling the model toward English output even when the base persona specified Persian; they are now translated to Persian. The base persona also gained an explicit enforcement line: "پاسخ کاملاً به فارسی بده. هرگز به انگلیسی پاسخ نده." (Respond entirely in Persian. Never respond in English.) Files: [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php:1098), [PromptBuilder.php](app/Modules/Chat/Services/PromptBuilder.php:178), [PromptSeeder.php](database/seeders/PromptSeeder.php).
- **`php artisan optimize` fails with "non-serializable" LogicException on l5-swagger analyser.** `AppServiceProvider::boot()` injected a `ReflectionAnalyser` object into `l5-swagger.defaults.scanOptions.analyser` at runtime, but the `config:cache` guard only checked `$_SERVER['argv']` for `config:cache`. Running `optimize` bypassed the guard because it invokes `config:cache` internally in the same process (argv stays `optimize`), so `var_export` could not serialize the object during config caching. The guard now also skips `optimize`. Files: [app/Providers/AppServiceProvider.php](app/Providers/AppServiceProvider.php:91-105).

### Added
- **Job-board status columns (`board_status`) for per-job kanban.** The kanban now groups candidates by their JobVision application-status label instead of the internal 5-value pipeline. Added nullable indexed `candidates.board_status` (separate from `candidates.status`, which remains `applied|reviewed|shortlisted|rejected|hired`) via [2026_11_21_000000_add_board_status_to_candidates_table.php](database/migrations/2026_11_21_000000_add_board_status_to_candidates_table.php). `JobVisionApplicationCrawler` extracts the label defensively from summary fields `status`/`applicationStatus`/`statusTitle`/`statusName` (string or `{title,titleEn,name,titleFa}`) and persists it on upsert. `GET /api/v1/hr/jobs` now returns `candidates_by_board_status` per job (keeps `candidates_by_status` and `candidate_count`); `GET /api/v1/hr/candidates` and `GET /api/v1/hr/candidates/search` rows include `board_status`. `KanbanBoardView.vue` builds columns dynamically from the selected job’s `candidates_by_board_status` (canonical statuses first, then by count) and groups by `c.board_status`; the candidate profile badge prefers `board_status`. Files: [JobVisionApplicationCrawler.php](app/Services/Talent/Crawlers/JobVisionApplicationCrawler.php), [JobPostController.php](app/Modules/HR/Http/Controllers/API/JobPostController.php), [CandidateController.php](app/Modules/HR/Http/Controllers/API/CandidateController.php), [CandidateKanbanSearchController.php](app/Modules/HR/Http/Controllers/API/CandidateKanbanSearchController.php), [KanbanBoardView.vue](resources/js/views/KanbanBoardView.vue), [candidate-profile.blade.php](resources/views/hr/candidate-profile.blade.php), [Candidate.php](app/Models/Candidate.php).
- **Per-job kanban + candidate profile page.** The kanban is scoped to a single job post with a job-status filter (فعال / غیرفعال / همه) and job selector. Clicking a candidate card opens the server-rendered profile (پرونده) instead of the JSON API. New: `GET /api/v1/hr/jobs?status=active|inactive|all&q=`; `candidates.job_post_id` (indexed, FK `set null`, backfilled from `raw_profile->>'job_post_id'`); `GET /hr/candidates/{id}` (`hr.candidates.show`) renders contact/skills/raw summary/job/assessments; `GET /api/v1/hr/candidates?job_post_id=X` and `GET /api/v1/hr/candidates/search?job_post_id=X` filter by job. Files: [2026_11_20_000000_add_job_post_id_to_candidates_table.php](database/migrations/2026_11_20_000000_add_job_post_id_to_candidates_table.php), [JobPostController.php](app/Modules/HR/Http/Controllers/API/JobPostController.php), [CandidateProfileController.php](app/Modules/HR/Http/Controllers/CandidateProfileController.php), [candidate-profile.blade.php](resources/views/hr/candidate-profile.blade.php), [KanbanBoardView.vue](resources/js/views/KanbanBoardView.vue), [openCandidate.js](resources/js/utils/openCandidate.js), [routes/web.php](routes/web.php), [routes/ui/api.php](routes/ui/api.php), [Candidate.php](app/Models/Candidate.php), [JobVisionApplicationCrawler.php](app/Services/Talent/Crawlers/JobVisionApplicationCrawler.php).
- **Swagger/OpenAPI documentation via l5-swagger.** Integrated `darkaonline/l5-swagger` with annotated controllers across Health, ATS, Chat, HR, Screening, Generative UI, Assessment, and Talent Acquisition modules. `GET /docs` serves the OpenAPI JSON spec and `GET /api/documentation` serves the Swagger UI. Analyser registered programmatically in `AppServiceProvider::boot()` (guarded against `config:cache` serialization). `config/l5-swagger.php` keys consolidated under `defaults`; analyser removed from config file. Files: [config/l5-swagger.php](config/l5-swagger.php), [AppServiceProvider.php](app/Providers/AppServiceProvider.php), [routes/ui/api.php](routes/ui/api.php), [HealthController.php](app/Http/Controllers/AI/HealthController.php), [ChatController.php](app/Modules/Chat/Http/Controllers/ChatController.php), [ATSController.php](app/Modules/ATS/Controllers/ATSController.php), [DepartmentController.php](app/Modules/HR/Http/Controllers/API/DepartmentController.php), [VerificationController.php](app/Http/Controllers/Screening/V3/VerificationController.php), [GenerativeUISchemaController.php](app/Http/Controllers/GenerativeUI/GenerativeUISchemaController.php), [AssessmentController.php](app/Modules/Assessment/AssessmentController.php), [TalentAcquisitionController.php](app/Http/Controllers/TalentAcquisitionController.php), [UserController.php](app/Modules/HR/Http/Controllers/API/UserController.php), [CandidateController.php](app/Modules/HR/Http/Controllers/API/CandidateController.php), [CandidateKanbanSearchController.php](app/Modules/HR/Http/Controllers/API/CandidateKanbanSearchController.php), [JobPostController.php](app/Modules/HR/Http/Controllers/API/JobPostController.php), [FormAssignmentController.php](app/Modules/HR/Http/Controllers/API/FormAssignmentController.php), [FormSubmissionReviewController.php](app/Modules/HR/Http/Controllers/API/FormSubmissionReviewController.php).


- **Unfinished/abandoned work audit (2026-11-18, workspace artifacts).** Recorded tasks/sessions with no evidence of continuation in this workspace (no follow-up commit or stash at audit time). Scope is limited to accessible repository artifacts; Kilo/Mimocode conversation databases (`~/.local/share/kilo/kilo.db`, `~/.local/share/mimocode/mimocode.db`) were not inspectable in this environment, and Laravel web session files in `storage/framework/sessions/` are HTTP sessions (not development tasks). `git stash list` was empty.
  - **Uncommitted working tree (in-progress, overlaps [.kilo/plans/1794955900000-kanban-per-job-url-and-fallback-plan.md](.kilo/plans/1794955900000-kanban-per-job-url-and-fallback-plan.md), modified 2026-11-18 12:08):** modified `.env.example`, `TODO.md`, `app/Http/Middleware/ApiAuthMiddleware.php`, `app/Http/Middleware/EnsureOtpAuthenticated.php`, `app/Models/Candidate.php`, `app/Modules/HR/Http/Controllers/API/CandidateController.php`, `app/Modules/HR/Http/Controllers/API/CandidateKanbanSearchController.php`, `app/Modules/HR/Http/Controllers/API/JobPostController.php`, `resources/js/views/KanbanBoardView.vue`, `resources/views/chat.blade.php`, `resources/views/hr/kanban.blade.php`, `routes/web.php`, `tests/Feature/HR/CandidateKanbanSearchTest.php`, `tests/Feature/HR/JobPostCandidateFilterTest.php`; untracked `app/Modules/HR/Http/Controllers/HRKanbanViewController.php`, `config/hr.php` (14 files changed, +394/−53, 2 untracked).
  - **Plan artifacts without completion markers (`[x]` not found) / no recorded closure:**
    - [.mimocode/plans/1794061612478-tidy-lagoon.md](.mimocode/plans/1794061612478-tidy-lagoon.md) — “Tracking JobVision download progress…” (analysis/options; no implementation record).
    - [.kilo/plans/1794373553397-jobvision-playwright-token-renewal.md](.kilo/plans/1794373553397-jobvision-playwright-token-renewal.md) — standalone Playwright JobVision token-renewal submodule (acceptance checklist open; `jobvision-token-renewal/` absent).
    - [.kilo/plans/1794820619609-safe-chat-progress-status-plan.md](.kilo/plans/1794820619609-safe-chat-progress-status-plan.md) — safe chat progress statuses (no chain-of-thought).
    - [.kilo/plans/1794823771825-progress-accordion-widget.md](.kilo/plans/1794823771825-progress-accordion-widget.md) — progress accordion widget.
    - [.kilo/plans/1794823771825-youse-vector-tools-mcp-plan.md](.kilo/plans/1794823771825-youse-vector-tools-mcp-plan.md) — vector DB tools / MCP-like protocol (open tasks; partial related code exists).
    - [.kilo/plans/1794823771825-implementation-todo.md](.kilo/plans/1794823771825-implementation-todo.md) — vector tools implementation TODO (extensive unchecked items).
    - [.kilo/plans/1794859392849-reasoning-hardening-e2e-tests.md](.kilo/plans/1794859392849-reasoning-hardening-e2e-tests.md) — reasoning-hardening E2E Playwright tests.
    - [.kilo/plans/1794903296974-modular-prompt-architecture.md](.kilo/plans/1794903296974-modular-prompt-architecture.md) — modular prompt architecture.
    - [.kilo/plans/1794911099840-unique-chat-url.md](.kilo/plans/1794911099840-unique-chat-url.md) — unique chat URL/history (remaining items noted in [TODO.md](TODO.md)).
    - [.kilo/plans/1794913475799-topic-driven-chat.md](.kilo/plans/1794913475799-topic-driven-chat.md) — topic-driven chat architecture.
    - [.kilo/plans/1794915046623-create-topic-command.md](.kilo/plans/1794915046623-create-topic-command.md) — `topics:create` artisan command.
    - [.kilo/plans/1794915735873-create-collection-command.md](.kilo/plans/1794915735873-create-collection-command.md) — `collections:create` artisan command (tests/open questions).
    - [.kilo/plans/1794917965985-three-issues-plan.md](.kilo/plans/1794917965985-three-issues-plan.md) — Arabic response bug, Pulse, admin guardrails (validation/open questions).
    - [.kilo/plans/1794919536198-admin-separate-login.md](.kilo/plans/1794919536198-admin-separate-login.md) — admin separate email/password login.
    - [.kilo/plans/1794923359486-chat-f857431f-no-final-answer.md](.kilo/plans/1794923359486-chat-f857431f-no-final-answer.md) — investigation: chat turn with no final answer (unresolved).
    - [.kilo/plans/1794931662579-chat-error-reload-button.md](.kilo/plans/1794931662579-chat-error-reload-button.md) — reload button on last assistant response.
    - [.kilo/plans/1794934000000-hr-candidates-kanban-plan.md](.kilo/plans/1794934000000-hr-candidates-kanban-plan.md) — HR kanban Elasticsearch search/scroll pagination/Vue widgets.
    - [.kilo/plans/1794941257980-hr-kanban-jobboard-status-plan.md](.kilo/plans/1794941257980-hr-kanban-jobboard-status-plan.md) — job-board status columns/per-job board/profile/crawl completion.
    - [.kilo/plans/1794950411447-candidate-profile-per-job-kanban-plan.md](.kilo/plans/1794950411447-candidate-profile-per-job-kanban-plan.md) — candidate profile page + per-job kanban.
    - [.kilo/plans/1794955900000-kanban-per-job-url-and-fallback-plan.md](.kilo/plans/1794955900000-kanban-per-job-url-and-fallback-plan.md) — per-job kanban URLs, board fallback, temp auth bypass (**overlaps current uncommitted work**).
    - [.kilo/plans/1795021553000-chat-actions-ui-improvement.md](.kilo/plans/1795021553000-chat-actions-ui-improvement.md) — chat actions/stats bar UI improvements.
    - `~/.local/share/kilo/plans/1794861924063-e2e-playwright-docker-plan.md` — E2E Playwright Docker setup (global Kilo data).
- **`test` chat collection.** Added `test` collection to `config/collections.php` pointing to `docs/test` (file-based source). Created `docs/test/sample.md` as a seed document. Enhanced `collections:create` artisan command with `--write` flag to write directly to `config/collections.php`, and added `make collection` / `make collections` targets to the `Makefile`. Files: [config/collections.php:141](config/collections.php), [app/Console/Commands/CreateCollectionCommand.php](app/Console/Commands/CreateCollectionCommand.php), [docs/test/sample.md](docs/test/sample.md), [Makefile](Makefile).
- **`test` chat topic.** Added `test` topic to `config/topics.php` referencing the `test` collection as its default collection. Enabled `retrieve_context`, `vector_search`, and `hybrid_search` tools. Files: [config/topics.php:22](config/topics.php).
- **`company-profile` chat topic + collection.** Added `company-profile` topic (label: "درباره شرکت") scoped exclusively to the new `company-profile` collection, with `retrieve_context`, `vector_search`, and `hybrid_search` tools. Added `company-profile` file-based collection to `config/collections.php` pointing to `docs/company-profile`. Seeded three Persian documents (`about.md`, `contact.md`, `services.md`) with company profile, contact, and services data. Files: [config/topics.php:53](config/topics.php), [config/collections.php:176](config/collections.php), [docs/company-profile/about.md](docs/company-profile/about.md), [docs/company-profile/contact.md](docs/company-profile/contact.md), [docs/company-profile/services.md](docs/company-profile/services.md).
- **Swagger/OpenAPI documentation (l5-swagger).** Installed `darkaonline/l5-swagger` and `doctrine/annotations`, published config, added `@OA` annotations to `HealthController`, `ChatController`, `ATSController`, `DepartmentController`, and `OpenApiInfo`. Configured `scanOptions` with `DocBlockAnnotationFactory` for docblock parsing and excluded pre-existing broken files (migrations, `HeadcountForecast`, `HRFormUpdateNotification`, etc.). Generated `storage/api-docs/api-docs.json` with 20 endpoints across Health, ATS, Chat, and HR tags. Swagger UI auto-registered at `/docs`; OpenAPI spec at `/api/documentation`. Files: [config/l5-swagger.php](config/l5-swagger.php), [config/app.php](config/app.php:191), [app/Http/Controllers/AI/HealthController.php](app/Http/Controllers/AI/HealthController.php), [app/Modules/Chat/Http/Controllers/ChatController.php](app/Modules/Chat/Http/Controllers/ChatController.php), [app/Modules/ATS/Controllers/ATSController.php](app/Modules/ATS/Controllers/ATSController.php), [app/Modules/HR/Http/Controllers/API/DepartmentController.php](app/Modules/HR/Http/Controllers/API/DepartmentController.php).

- **UUID for every chat part (conversations, messages, errors, guests).** Every chat entity now carries a stable UUID: `chat_conversations.guest_uuid` links guest conversations to a guest session; `chat_messages.uuid` (backfilled + unique) and `chat_messages.error_uuid` identify messages and linked errors; new `chat_guests` and `chat_errors` tables persist guest sessions and error records. `ChatConversation`/`ChatMessage` expose fillable/casts for the new columns; new `ChatGuest` and `ChatError` models. `DatabaseConversationRepository` resolves/reuses conversations by `slug_id` and stores messages idempotently by `uuid`. `POST /api/v1/chat/conversations` is now guest-accessible (moved out of `auth:sanctum`), accepts optional `guest_uuid`, and returns `id`, `slug_id`, `guest_uuid`, `created_at`. `POST /api/v1/chat/completions` accepts optional `conversation_uuid`, `message_uuid`, `guest_uuid` and persists errors to `chat_errors`. Migrations: `add_guest_uuid_to_chat_conversations_table`, `add_uuid_to_chat_messages_table` (backfill + unique index), `create_chat_guests_table`, `create_chat_errors_table`. Files: [add_guest_uuid_to_chat_conversations_table.php](database/migrations/2026_11_23_140000_add_guest_uuid_to_chat_conversations_table.php), [add_uuid_to_chat_messages_table.php](database/migrations/2026_11_23_141000_add_uuid_to_chat_messages_table.php), [create_chat_guests_table.php](database/migrations/2026_11_23_142000_create_chat_guests_table.php), [create_chat_errors_table.php](database/migrations/2026_11_23_143000_create_chat_errors_table.php), [ChatConversation.php](app/Modules/Chat/Models/ChatConversation.php), [ChatMessage.php](app/Modules/Chat/Models/ChatMessage.php), [ChatGuest.php](app/Modules/Chat/Models/ChatGuest.php), [ChatError.php](app/Modules/Chat/Models/ChatError.php), [DatabaseConversationRepository.php](app/Modules/Chat/Repositories/DatabaseConversationRepository.php), [ConversationRepositoryInterface.php](app/Modules/Chat/Contracts/ConversationRepositoryInterface.php), [ConversationHistoryService.php](app/Modules/Chat/Services/ConversationHistoryService.php), [ChatController.php](app/Modules/Chat/Http/Controllers/ChatController.php), [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php), [routes/ui/api.php](routes/ui/api.php), [chat.blade.php](resources/views/chat.blade.php).

### Changed
- **Guardrail keys are centralized and candidate-name hiding is intent-aware.** `GuardrailSettingsManager` now owns the admin-exposed key list as public `ADMIN_KEYS`, so the controller only maps labels and cannot diverge from the manager; `candidate_names_enabled` is shown in the admin UI as "Candidate Names Detection". `isEnabled(string $key, ?string $intent = null)` consults `rules_json.allowed_intents` for `candidate_names_enabled`: a listed intent enables names even when the global flag is off, while unlisted intents fall back to the global flag. `PromptBuilder::formatContext()` accepts the detected intent and forwards it to the privacy rule, and `ChatQueryService::groundWithContext()` threads the classified intent to both RAG paths. Files: [GuardrailSettingsManager.php](app/Modules/Chat/Services/GuardrailSettingsManager.php), [GuardrailSettingsController.php](app/Http/Controllers/Admin/GuardrailSettingsController.php), [PromptBuilder.php](app/Modules/Chat/Services/PromptBuilder.php), [ChatQueryService.php](app/Modules/Chat/Services/ChatQueryService.php).
- **BDD (Behat) now runs against `.env.testing` (sqlite :memory:) instead of the dev database.** `FeatureContext::beforeSuite()` booted Laravel without `APP_ENV=testing`, so Behat loaded the dev `.env` (pgsql/`sima`) and scenarios — which include destructive steps like `Candidate::query()->delete()` to reset state — wiped real development data (the kanban board was left showing 3 test candidates). The bootstrap now forces `APP_ENV=testing` before booting (so Laravel loads `.env.testing` → sqlite `:memory:`) and runs `migrate` once per Behat process to build the in-memory schema. The `theCandidatesTableContainsCandidates` step additionally refuses to clear any table unless the connection is sqlite (defense in depth). Added a fixed `APP_KEY` to `.env.testing` (required by the `EncryptCookies`/`StartSession` middleware now on the `api` group). Files: [tests/Feature/BDD/FeatureContext.php:18](tests/Feature/BDD/FeatureContext.php), [.env.testing](.env.testing).

### Changed
- **API routes now start the session so the SPA can authenticate with its web session cookie.** The kanban/chat SPA calls `/api/v1/hr/*` with `credentials: 'same-origin'`, relying on the `sima-dev-session` cookie, but `routes/ui/api.php` is mounted in Laravel's `api` middleware group, which by default contains only `throttle` + `SubstituteBindings` — no `EncryptCookies` or `StartSession`. As a result `$request->user('web')` inside `ApiAuthMiddleware` was always `null` on API calls and every browser request returned 401 (the `/hr/kanban` page itself loaded fine because it is a `web` route). `bootstrap/app.php` now prepends `EncryptCookies` + `StartSession` to the `api` group so the web guard resolves for session-authenticated API calls; Bearer-token (Sanctum) callers are unaffected. Added a fixed `APP_KEY` to `phpunit.xml` (the test env previously had none, which any cookie/session middleware requires). Files: [bootstrap/app.php:40](bootstrap/app.php), [phpunit.xml:30](phpunit.xml).

### Changed
- **`SearchService::formatResults()` now exposes `status` and `education_level`.** ES candidate hits previously omitted both, so the kanban board could not group Elasticsearch results into status columns. The formatted DTO now includes `status` (defaulting to `applied`) and `education_level` alongside the existing fields (`app/Services/Search/Services/SearchService.php`). This is additive and backward-compatible.
- **Behat `FeatureContext` syntax repaired.** The context had seven stray `}` braces that prematurely closed the class (parse error at line 854), which prevented Behat from loading any feature. The braces were removed so the suite loads; the existing (previously unreachable) step definitions now parse cleanly (`tests/Feature/BDD/FeatureContext.php`).

### Fixed
- **Test suite could migrate the pgsql dev database through Telescope.** The cached app config resolves `telescope.storage.database.connection` from `DB_CONNECTION=pgsql`, and the Telescope migration honors that key instead of the test connection, so `RefreshDatabase` attempted to create `telescope_entries` on the `sima` database during tests. `tests/TestCase.php` now pins the Telescope connection to `sqlite` alongside the existing sqlite/array pins. Files: [tests/TestCase.php:44](tests/TestCase.php).
- **HR API endpoints return 401 for Sanctum Bearer tokens.** `/api/v1/hr/candidates` and sibling routes use `ApiAuthMiddleware`, which only checked the default `web` (session) guard via `$request->user()`. Sanctum Personal Access Tokens (`Authorization: Bearer <token>`) were never validated on these routes, so API/SPA callers — including the Kanban board at `/hr/kanban` — received 401 even with a valid token. `ApiAuthMiddleware` now checks both the `web` (session) and `sanctum` (token) guards, so callers can authenticate with either a web session or a Bearer token. Files: [app/Http/Middleware/ApiAuthMiddleware.php:24](app/Http/Middleware/ApiAuthMiddleware.php).
- **Pulse dashboard "incomplete object" 500 error.** Pulse's `Servers` Livewire component caches dashboard data containing `Illuminate\Support\Collection`, `stdClass`, and `Carbon\CarbonImmutable` instances in Redis. With `cache.serializable_classes` set to `false`, Laravel unserializes cache values with `allowed_classes => false`, turning every cached object into a `__PHP_Incomplete_Class`. Calling `$servers->isNotEmpty()` on the incomplete object in `vendor/laravel/pulse/resources/views/livewire/servers.blade.php:31` then throws an Internal Server Error. Changed `config/cache.php:134` to permit unserialization of `Illuminate\Support\Collection`, `stdClass`, and `Carbon\CarbonImmutable` from cache, restoring the objects correctly while still blocking all other classes.

- **`Undefined variable $topicSlug` in `completeWithCollection()` causing 500 on `/api/v1/chat/query`.** `ChatQueryService::completeWithCollection()` used `$topicSlug` at lines 896 and 1003 (passed to `sanitizeForDisplay()`) but never declared it — the method accepts `$collectionName` directly, not a topic slug. Added `$topicSlug = null;` after `$intentName` initialization so the legacy query endpoint no longer throws an `ErrorException`. Files: [ChatQueryService.php:875](app/Modules/Chat/Services/ChatQueryService.php).

- **Chat tool-loop exhaustion dropped the final answer.** When the model kept requesting tools until `maxToolRounds` was exhausted (or repeated the same call), `ChatQueryService::forceFinalAnswer()` returned raw, unsanitized content that `sanitizeAssistantContent()` could collapse to an empty string (e.g. reasoning-only synthesis), so the whole turn errored with no assistant message (`app/Modules/Chat/Services/ChatQueryService.php:486-523` and `1997-2044`). Forced synthesis is now sanitized before the emptiness check, and when it yields no usable content but tools executed, the service falls back to a server-defined summary of executed tool results (`buildForcedToolSummary`, `app/Modules/Chat/Services/ChatQueryService.php`) using only allowlisted `ProgressStatus` tool labels — never model output or raw tool arguments. Added the server-defined `ProgressStatus::FORCED_SYNTHESIS_FALLBACK` constant (`app/Modules/Chat/Services/ProgressStatus.php`).
- **Stray typo in the no-tools empty-answer error.** `completeWithoutToolsTurn` emitted `پاسخ-final القا تولید نشد...` instead of the canonical `پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.` used everywhere else (`app/Modules/Chat/Services/ChatQueryService.php:2335`).

### Added
- **HR Kanban Elasticsearch search endpoint.** New `GET /api/v1/hr/candidates/search` (auth via `ApiAuthMiddleware`, placed before `candidates/{id}`) delegates to the existing `SearchService::searchCandidates()` against the `sima_candidates` index with params `q`, `skills`, `location`, `experience_min/max`, `employment_type`, `education_level`, `limit` (≤100) and `offset`. Returns `{results, total, took, source, degraded}`. When Elasticsearch is unreachable it degrades gracefully to a driver-portable SQL `LIKE` search (never 500s) and flags `source: "database"`, `degraded: true`. New `KanbanStatusGrouper` groups flat candidate rows into the fixed `applied/reviewed/shortlisted/rejected/hired` columns (archived excluded, unknown statuses appended) — shared by the API/tests. Files: [app/Modules/HR/Http/Controllers/API/CandidateKanbanSearchController.php](app/Modules/HR/Http/Controllers/API/CandidateKanbanSearchController.php), [app/Modules/HR/Services/KanbanStatusGrouper.php](app/Modules/HR/Services/KanbanStatusGrouper.php), [routes/ui/api.php](routes/ui/api.php).
- **Vue kanban board with scroll pagination, search and generative-UI widgets.** `kanban.blade.php` is now a thin Blade shell that renders `<div id="app">` (Vue mounts client-side; `ensureOtp` still guards the route server-side). New `KanbanBoardView.vue` (debounced search box, scroll-to-load-more over SQL `page`/`per_page` and ES `limit`/`offset`, total-count badge with SQL/ES labelling, error/empty states, and the ported floating chat + generative-UI widgets), `KanbanColumnWidget.vue` (renders a status column of cards through `WidgetRenderer`), `KanbanCardWidget.vue`, and `ChatTableWidget.vue` / `ChatCardWidget.vue` for `chat_table`/`chat_card` schemas. Added `chat_table`/`chat_card`/`kanban_column` to `WidgetRenderer`'s typeMap, `App.vue` now renders `KanbanBoardView` directly (the SPA mounts only on the kanban page; no `vue-router` dependency is introduced), and the `#app` mount in `main.js` is guarded so only the kanban page boots the SPA. Files: [resources/views/hr/kanban.blade.php](resources/views/hr/kanban.blade.php), [resources/js/views/KanbanBoardView.vue](resources/js/views/KanbanBoardView.vue), [resources/js/widgets/KanbanColumnWidget.vue](resources/js/widgets/KanbanColumnWidget.vue), [resources/js/components/KanbanCardWidget.vue](resources/js/components/KanbanCardWidget.vue), [resources/js/widgets/ChatTableWidget.vue](resources/js/widgets/ChatTableWidget.vue), [resources/js/widgets/ChatCardWidget.vue](resources/js/widgets/ChatCardWidget.vue), [resources/js/components/WidgetRenderer.vue](resources/js/components/WidgetRenderer.vue), [resources/js/App.vue](resources/js/App.vue), [resources/js/main.js](resources/js/main.js).
- **Kanban search TDD + BDD coverage.** Feature/unit tests for the search endpoint (401 unauth, ES shape + `status` defaulting, `limit`/`offset` passthrough, 100 cap, SQL-fallback degradation, offset pagination, empty state, and the unchanged paginated SQL `candidates` endpoint) plus a `KanbanStatusGrouper` unit test and a `kanban-search.feature` Behat suite with step definitions. Files: [tests/Feature/HR/CandidateKanbanSearchTest.php](tests/Feature/HR/CandidateKanbanSearchTest.php), [tests/Unit/HR/KanbanStatusGrouperTest.php](tests/Unit/HR/KanbanStatusGrouperTest.php), [tests/Behavior-Driven-Development/kanban-search.feature](tests/Behavior-Driven-Development/kanban-search.feature), [tests/Feature/BDD/FeatureContext.php](tests/Feature/BDD/FeatureContext.php).

### Added
- **Chat forced-synthesis regression tests.** `tests/Feature/ChatTools/ToolCallingSpecTest.php` now covers tool-loop exhaustion with reasoning-only synthesis falling back to the tool-result summary, and the max-rounds path succeeding with the fallback when tools executed.

- **Admin separate login (email/password).** Public admin-only login at `/admin/login` (feature-flagged via `ADMIN_SEPARATE_LOGIN_ENABLED` in [config/auth.php](config/auth.php)) so admins can reach `/admin/guardrails` and `/pulse` without OTP. New `AdminLoginController` (show/login, admin-role enforcement, non-admin logout+error) and RTL login view. Routes registered outside `ensureOtp`. Files: [app/Http/Controllers/Admin/AdminLoginController.php](app/Http/Controllers/Admin/AdminLoginController.php), [resources/views/admin/login.blade.php](resources/views/admin/login.blade.php), [config/auth.php](config/auth.php), [routes/web.php](routes/web.php), [.env](.env).
- **Laravel Pulse production monitoring.** Admin-only dashboard at `/pulse` (database recorder, `viewPulse` gate). Installed `laravel/pulse`, published config/assets/migrations, enabled `PULSE_ENABLED`/`PULSE_STORAGE_DRIVER`. Files: [config/pulse.php](config/pulse.php), [app/Providers/AppServiceProvider.php:56](app/Providers/AppServiceProvider.php), [.env](.env).
- **Admin chat guardrails (from fetures/fine-tune).** Runtime-toggleable heuristic guardrails (PII, injection, toxicity, language, FAQ, cost) at `/admin/guardrails` (admin only). New `GuardrailSettingsManager`, `ChatGuardrailSetting`, `GuardrailSettingsController`, migration, Blade view, `guardrails` defaults in `config/chat.php`, and `isEnabled()` gating in `SecurityModerator`. Files: [app/Modules/Chat/Services/GuardrailSettingsManager.php](app/Modules/Chat/Services/GuardrailSettingsManager.php), [app/Modules/Chat/Models/ChatGuardrailSetting.php](app/Modules/Chat/Models/ChatGuardrailSetting.php), [app/Http/Controllers/Admin/GuardrailSettingsController.php](app/Http/Controllers/Admin/GuardrailSettingsController.php), [database/migrations/2026_11_15_120000_create_chat_guardrail_settings_table.php](database/migrations/2026_11_15_120000_create_chat_guardrail_settings_table.php), [resources/views/admin/guardrails.blade.php](resources/views/admin/guardrails.blade.php), [config/chat.php](config/chat.php), [app/Modules/Chat/Services/SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php), [routes/web.php:57](routes/web.php).
- **Unique URL per chat with browser history support.** `/chat` now accepts an
  optional chat id (`/chat/{chat?}`) so every conversation gets its own URL and
  participates in back/forward navigation. The first outgoing message mints a
  `crypto.randomUUID()` id, pushes `/chat/{id}` with `window.history.pushState`,
  and the message list is persisted to `localStorage` (`sima_chat_<id>`) after
  each turn; reloading the URL or navigating back/forward re-renders the
  conversation from storage (`popstate` handler). The "clear" action resets the
  URL to `/chat` and shows the empty state while keeping the old conversation
  reachable via Back. Message format is stored with each assistant turn so
  restored widgets render identically, and `messagesFromHistory()` keeps the
  `format` key out of the request payload sent to the completions endpoint.
  Note: the inline script shadows the History API with `let history = []`, so
  all History API access goes through `window.history`.
  Files: [routes/web.php:14](routes/web.php),
  [resources/views/chat.blade.php:915](resources/views/chat.blade.php),
  [resources/views/chat.blade.php:961](resources/views/chat.blade.php),
  [resources/views/chat.blade.php:1370](resources/views/chat.blade.php),
  [resources/views/chat.blade.php:2334](resources/views/chat.blade.php),
  [tests/Feature/ChatUrlPageTest.php](tests/Feature/ChatUrlPageTest.php).
- **Modular prompt architecture.** Replaced the frontend-owned hardcoded
  `SYSTEM_PROMPT` with a database-driven, intent-aware prompt system. New
  `prompts` table (+ migration, `Prompt` model, `PromptRepository`) stores
  versioned base/topic/classifier templates seeded with the current persona and
  intent-specific instructions (`database/migrations/...create_prompts_table.php`,
  `app/Modules/Chat/Models/Prompt.php`,
  `app/Modules/Chat/Repositories/PromptRepository.php`,
  `database/seeders/PromptSeeder.php`). Added `LLMClassifier` service for
  low-temperature JSON intent classification with deterministic `IntentParser`
  fallback (`app/Modules/Chat/Services/LLMClassifier.php`), and extended
  `PromptBuilder` with `buildSystemPrompt()` to assemble base + topic templates
  server-side (`app/Modules/Chat/Services/PromptBuilder.php`). `ChatQueryService`
  now classifies intent via the LLM classifier and injects the assembled system
  prompt in both `complete()` and `completeWithTools()`; the frontend
  `SYSTEM_PROMPT` was removed from `resources/views/chat.blade.php` and the
  client now sends only messages. Added `classifier` and `prompts` config
  sections to `config/chat.php`. Binds for `PromptRepository`, `LLMClassifier`,
  and updated `PromptBuilder` added to `ChatServiceProvider`.
  Files: [app/Modules/Chat/Services/ChatQueryService.php],
  [resources/views/chat.blade.php], [config/chat.php],
  [app/Providers/ChatServiceProvider.php].

- **HR candidates Kanban board (`/hr/kanban`).** Added a read-only Kanban board
  that groups candidates into the five pipeline columns (applied / reviewed /
  shortlisted / rejected / hired) using the existing `GET /api/v1/hr/candidates`
  endpoint, so recruiters can scan the whole pipeline instead of a paginated
  table. The board walks every page (`per_page=100`, `include_rejected=1`),
  renders cards with name/email/phone, the first four skills, experience,
  source and created date, and follows the existing RTL + Alpine.js conventions
  of the HR views. Files: [routes/web.php:45](routes/web.php),
  [resources/views/hr/kanban.blade.php:1](resources/views/hr/kanban.blade.php),
  [resources/views/partials/top-menu.blade.php:9](resources/views/partials/top-menu.blade.php).
- **Opt-in `include_rejected` for the candidates index API.** The
  `CandidateController@index` base query always excluded `rejected` (and
  `archived`) candidates, so a `rejected` pipeline column could never be
  populated. Added a backward-compatible `include_rejected` boolean that, when
  set, keeps `archived` excluded but includes `rejected`. Default behaviour is
  unchanged, so the existing table view and other API consumers are unaffected.
  Files: [app/Modules/HR/Http/Controllers/API/CandidateController.php:26](app/Modules/HR/Http/Controllers/API/CandidateController.php),
  [app/Http/Requests/IndexCandidatesRequest.php:22](app/Http/Requests/IndexCandidatesRequest.php).
- **Tool-loop hardening (forced synthesis + duplicate-call detection).** When
  the model exhausts the round budget or repeats the same tool call in
  consecutive rounds without producing a final answer, `ChatQueryService` now
  forces one synthesis pass with tools disabled (new `forceFinalAnswer()` /
  `toolCallSignature()` helpers) so the user still gets an answer instead of a
  hard `tool_loop_limit` error. The `tool_loop_limit` error is only returned
  when even forced synthesis yields nothing. Applied to both the completions and
  streaming paths (`app/Modules/Chat/Services/ChatQueryService.php`).
- **Empty-result hint for search tools.** `vector_search` and `hybrid_search`
  now return an explicit `hint` when a collection yields no results (e.g. the
  vector index has not been built), telling the model not to keep retrying the
  same search (`app/Modules/Chat/Tools/VectorSearchTool.php`,
  `app/Modules/Chat/Tools/HybridSearchTool.php`).
- **Vector search tools for `youse` (MCP-like tool calling).** Added three
  server-side tools registered in `ToolRegistry`: `vector_search` (pgvector
  semantic search over any registered collection, returning a model-optimized
  ranked summary with ids, titles, similarity scores and snippets —
  `app/Modules/Chat/Tools/VectorSearchTool.php:1`), `hybrid_search`
  (keyword + vector search with RRF fusion for technical queries with exact
  terms — `app/Modules/Chat/Tools/HybridSearchTool.php:1`), and `job_analysis`
  (parses a free-form job description into the `candidates` requirements
  matrix via a dedicated LLM prompt — `app/Modules/Chat/Tools/JobAnalysisTool.php:1`).
  Each tool validates its collection against `CollectionRegistry`, clamps
  `top_k`, applies a distance threshold, and returns a compact summary instead
  of raw chunks.
- **Tool domains and MCP-like protocol metadata.** `ToolTrait` (and
  `CallableToolAdapter`) now expose `domain()` (default `general`) and
  `protocol()` (version/category/streaming), and `ToolRegistry::definitions()`
  can filter the exported tool set by domain and optionally attach `protocol`
  metadata. Tools declare their domain: `candidates`/`screen_candidate`/
  `job_analysis` → `talent`, `vector_search`/`hybrid_search` → `search`,
  `render_dynamic_ui` → `ui`. The on-the-wire format sent to the LLM is
  unchanged unless protocol metadata is explicitly requested
  (`app/Modules/Chat/Tools/ToolRegistry.php:1`).
- **Chat system prompt tool-routing guidance.** The hardcoded `SYSTEM_PROMPT`
  in the chat view now teaches `youse` when to pick each tool (vector_search vs
  hybrid_search vs job_analysis→candidates→screen_candidate) with Persian and
  English routing examples (`resources/views/chat.blade.php:908`).
- **Per-tool default arguments and soft timeout config.** Added
  `chat.tools.defaults.*` (top_k, score_threshold, evidence-term extraction)
  and `chat.tools.timeout_seconds` for a best-effort per-call timeout budget
  (`config/chat.php:1`).
- **`topics:create` artisan command.** New
  `App\Console\Commands\CreateTopicCommand` (`topics:create {slug?}`) that
  interactively prompts for topic fields (slug, label, description, icon,
  enabled, sort_order, default_collection, collections, allowed_tools,
  examples) with sensible defaults, validates slug uniqueness against both
  `config/topics.php` and the `topics` table, inserts/updates the DB row, and
  prints a config snippet for `config/topics.php` instead of overwriting config
  automatically. Auto-registered through `Console\Kernel` command discovery.
  Files: [app/Console/Commands/CreateTopicCommand.php:1],
  [tests/Feature/Console/CreateTopicCommandTest.php:1].

- **`collections:create` artisan command.** New
  `App\Console\Commands\CreateCollectionCommand` (`collections:create {name?}`)
  that interactively prompts for collection fields (name, label, description,
  source_type, source_table/source_dir, text_columns, display_columns,
  label_column, doc_type, enabled) with sensible defaults, validates the name
  against `config/collections.php` keys and the source table against the schema,
  inserts/updates the `collections` DB row, and prints a `config/collections.php`
  snippet instead of overwriting config automatically. Auto-registered through
  `Console\Kernel` command discovery. Also adds the missing `source_dir` column
  to the `collections` table (referenced by `CollectionRegistry` and
  `CollectionIndexer` for files-backed collections but absent from the original
  migration). Files:
  [app/Console/Commands/CreateCollectionCommand.php:1],
  [tests/Feature/Console/CreateCollectionCommandTest.php:1],
  [database/migrations/2026_11_19_000000_add_source_dir_to_collections_table.php:1].

- **Circular chat widget + generative UI on the HR Kanban board.** Added a
  floating circular chat button on `/hr/kanban` that opens a chat panel with an
  SSE consumer for the existing `POST /api/v1/chat/completions` endpoint. When
  the user asks about candidates, the frontend calls the existing
  `POST /api/v1/generative-ui/dashboard-schema` endpoint for `chat_table` /
  `chat_card` widgets and renders matching candidates inside the board, with
  card clicks opening the existing `GET /api/v1/hr/candidates/{id}` detail. No
  new controllers, models, or migrations were added. Files:
  [resources/views/hr/kanban.blade.php:1](resources/views/hr/kanban.blade.php).

### Changed

- **`VectorRetrieval::search()` returns row identity.** The mapped result now
  includes `id`, `collection`, `source_id` and `chunk_index` alongside the
  existing `content`/`metadata`/`distance`/`doc_type` keys so downstream tools
  can reference results without re-querying (`app/Modules/Chat/Rag/VectorRetrieval.php:59`).
- **`ToolRegistry::call()` emits trace-correlated logs and a soft-timeout
  warning.** Each call generates a correlation id included in failure logs, and
  a warning is logged when a tool exceeds `chat.tools.timeout_seconds`
  (`app/Modules/Chat/Tools/ToolRegistry.php:185`).
- **Containerized Playwright e2e runner.** Added `docker-compose.e2e.yml`, which
  joins the external `sima-dev_sima-dev` bridge network and runs the domain
  Playwright suite from the `mcr.microsoft.com/playwright:v1.64.1-noble` image
  (matching `@playwright/test` 1.64.1) against nginx at `http://sima-nginx:80`.
  The runner gates on `GET /up` readiness before invoking Playwright and accepts
  an optional `SPEC` env var to scope a single spec file
  (`docker-compose.e2e.yml:1`).
- **Tool calling specification tests and conversation state.** Added focused
  coverage for flag enforcement, registry resolution, callable-tool registration,
  malformed JSON, authorization rejection, fallback classification, max rounds,
  tool-result role/id, database-backed conversation context, and streaming
  sanitization (`tests/Feature/ChatTools/ToolCallingSpecTest.php:1`). The
  `chat_conversations.context` column is an additive, nullable JSON field with a
  safe Eloquent cast and reversible migration
  (`database/migrations/2026_11_15_000000_add_context_to_chat_conversations_table.php:1`).
- **Canonical progress-status vocabulary and reasoning hardening.** Added
  `App\...\Chat\...\Services\ProgressStatus` as the single source of truth for
  chat progress SSE events. Status text is server-defined and derived only from
  known pipeline phases and allowlisted tool labels — never from model output,
  reasoning, or free-form LLM text — so no chain-of-thought can leak through a
  "progress" label (`app/Modules/Chat/Services/ProgressStatus.php:1`). Added unit
  coverage for the vocabulary and the sanitizer (`tests/Feature/ProgressStatusTest.php:1`,
  `tests/Feature/ChatQueryServiceStripMonologueTest.php:1`).

### Changed

- **`reasoning_details` added to the canonical forbidden-fields vocabulary.**
  The provider was already stripping `reasoning_details`, but the canonical
  list in `ProgressStatus` omitted it, creating a vocabulary mismatch. Added
  `reasoning_details` to `ProgressStatus::FORBIDDEN_FIELDS` so every guard in
  the pipeline agrees on the full set of reasoning-like keys
  (`app/Modules/Chat/Services/ProgressStatus.php:98`).
- **Provider reasoning-stripping now uses the canonical forbidden-fields list.**
  `MimoAdapterChatProvider::dropReasoningFields()` no longer maintains its own
  hardcoded list of reasoning-like keys; it delegates to
  `ProgressStatus::FORBIDDEN_FIELDS` so the canonical vocabulary is the single
  source of truth for what must never reach the client
  (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:170`).
- **Duplicate `tool_execution_start` SSE event removed.**
  `ChatQueryService::completeWithToolsStreaming()` yielded the
  `tool_execution_start` event twice per tool call, causing duplicate
  progress entries in the UI. The duplicate yield was removed
  (`app/Modules/Chat/Services/ChatQueryService.php:1678`).
- **Deterministic candidate-search path no longer leaks raw tool args.**
  The streaming shortcut that runs `candidates` directly from a matched
  profile previously included the raw `args` payload in the
  `tool_execution_start` event, violating the allowlisted-label policy. The
  event now carries only `tool`, `tool_label`, and `id`, matching the
  model-driven tool path
  (`app/Modules/Chat/Services/ChatQueryService.php:1574`).
- **`reasoning` rendering removed from the progress-widget detail panel.**
  `addStepToProgressWidget()` in `chat.blade.php` previously rendered a
  "استدلال / Reasoning" collapsible section whenever the server passed a
  `reasoning` metadata key. Because the SSE guard is supposed to prevent that
  field from ever reaching the client, the renderer was defense-in-depth at
  best and a leak at worst. The `reasoning` detail block was removed
  (`resources/views/chat.blade.php:1586`).
- **`public/chat.html` reasoning guard updated to canonical vocabulary.**
  The client-side reasoning guard in `handleSSEEvent()` now uses the same
  key list as the server (`reasoning_details` included) and the duplicate
  status-event guard was merged into the single top-of-function guard
  (`public/chat.html:429`).
- **E2E base URLs default to the nginx port.** The stale `localhost:8089`
  default (a non-existent port) was corrected to `localhost:8015` in both the
  Playwright config and the API spec so host-run tests target the real dev nginx
  (`tests/e2e/playwright.config.ts:11`, `tests/e2e/tests/0-req-chat.spec.ts:3`).
  Container runs override this via `BASE_URL=http://sima-nginx:80`.
- **Chat progress statuses are canonical and reasoning-proof.** The orchestrator
  now emits only steps declared in `ProgressStatus::STEPS` (`reviewing`,
  `retrieving_context`, `context_ready`, `tool_running`, `tool_done`,
  `synthesizing`, `finalizing`) via the `statusEvent()` helper. Legacy
  non-canonical steps (`analyzing`, `context`, `preparing_answer`,
  `preparing_candidate_search`, `executing tool`) are removed. Tool progress
  events carry an allowlisted `tool_label` and never raw tool names, arguments,
  or sensitive result bodies. Both the public `chat.html` and the Blade
  `chat.blade.php` frontends were updated to the canonical map and now drop any
  reasoning-like field (`reasoning`, `reasoning_content`, `thought`, `analysis`,
  `chain_of_thought`, `cot`, …) from any SSE payload before rendering
  (`app/Modules/Chat/Services/ChatQueryService.php:1188`,
  `public/chat.html:426`, `resources/views/chat.blade.php:1042`).
- **Upstream reasoning fields are dropped at the provider boundary.**
  `MimoAdapterChatProvider::complete()` now runs its response through
  `dropReasoningFields()` before returning, stripping top-level, per-message,
  and streaming-delta reasoning fields plus embedded
  `` content. Reasoning is never forwarded to the chat service, the SSE
  stream, or persisted messages
  (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:139`).
  The `FORBIDDEN_FIELDS` constant in `ProgressStatus` now includes
  `reasoning_details` and `MimoAdapterChatProvider` references that canonical
  list instead of a hardcoded copy
  (`app/Modules/Chat/Services/ProgressStatus.php:98`,
  `app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:177`).
- **Duplicate `tool_execution_start` emission fixed.** The candidate-search
  streaming path in `ChatQueryService` no longer emits a duplicate
  `tool_execution_start` event, and no longer leaks raw tool `args` in the
  event payload
  (`app/Modules/Chat/Services/ChatQueryService.php:1574`).
- **Frontend reasoning guard hardened.** Both JS guard arrays in
  `chat.blade.php` (`status` event and `assistant_message` event handlers) now
  include `reasoning_details`. The `addStepToProgressWidget` detail check no
  longer checks for `metadata.reasoning`, and the JSDoc no longer mentions it
  (`resources/views/chat.blade.php`).
- **Logout link and `msg` declaration fixed.** `profile.blade.php` restored the
  `msg` element reference used by `showMsg()`; `top-menu.blade.php` restored
  the `simaOpenVersion` click listener accidentally replaced by the logout
  link handler
  (`resources/views/profile.blade.php`,
  `resources/views/partials/top-menu.blade.php`).

- **Tool calling is flag-authoritative.** Caller-supplied tool definitions no
  longer bypass `chat.tools.enabled`; when the flag is off, the existing no-tool
  path is used unchanged. Client tools remain opt-in through
  `chat.tools.allow_client_tools` and still cannot expand the executable registry
  allowlist (`app/Modules/Chat/Services/ChatQueryService.php:849`,
  `config/chat.php:75`).
- **Provider fallback is limited to infrastructure failures.** HTTP 5xx,
  connection failures, and transport errors still fall back to Ollama, while 4xx
  provider request errors propagate without fallback
  (`app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:125`,
  `app/Modules/Chat/Tools/ProviderRequestException.php:1`).
- **Tool read/write classification is corrected.** The previous
  `(bool) config(...) === 'write'` expression always evaluated to read-only;
  default and callable tools now honor the configured classification
  (`app/Modules/Chat/Tools/ToolTrait.php:70`,
  `app/Modules/Chat/Tools/ToolRegistry.php:67`).

### Fixed
- **UiRenderer cache predictability + constructor recursion (task-wbs-043).** The default optimizer was built as `new WidgetCompositionOptimizer(new self())`, recursing until OOM — a default-constructed `UiRenderer` could never render; it now wraps the instance being constructed ([UiRenderer.php:42](app/Services/UI/Rendering/UiRenderer.php:42), and the optimizer's undeclared `$config` property is declared). Cache keys are now deterministic: `generateCacheKey()` deep-normalizes copies (associative keys sorted recursively, list order preserved) instead of shallow in-place `ksort` ([UiRenderer.php:124](app/Services/UI/Rendering/UiRenderer.php:124)). Entries carry `created_at`/`expires_at` timestamps with a configurable TTL (`cache_ttl_seconds`, default 300; expired entries drop on lookup and purge from stats). `getCacheStats()` reports hits/misses/total lookups and hit rate as a percentage (`hit_rate_percent`, 0–100), `clearCache()` resets counters, and eviction is proper FIFO (oldest first, repeated until within `max_cache_size`; hits don't refresh position). Covered by [UiRendererCacheTest.php](tests/Unit/UI/UiRendererCacheTest.php) (12 tests).
 
 - **Chat responds in Arabic instead of Persian.** The base persona prompt declared `user_language` as a variable but never referenced `{{user_language}}`, so the LLM received no language instruction and defaulted to Arabic (shared Unicode block with Persian). Added the directive `The user is writing in {{user_language}}. Respond in {{user_language}}.` to the base persona content and re-seeded. File: [database/seeders/PromptSeeder.php:31](database/seeders/PromptSeeder.php).
 - **`chat:index` (and other module) console commands were never registered.**
  `ChatIndexCommand` lived in `app/Modules/Chat/Console/Commands/` but the app
  uses the framework's base console kernel with `withCommands()` discovery, so
  the module commands were never wired — `php artisan chat:index` failed with
  "There are no commands defined in the chat namespace", leaving the vector
  index (`document_chunks`) empty and causing `vector_search` to loop until
  `tool_loop_limit`. Registered the module command directory via
  `->withCommands([...])` in `bootstrap/app.php`. Root cause of the reported
  "Tool execution exceeded the configured maximum number of rounds" error.
- **Markdown-render e2e mock targeted the wrong endpoint.** The browser spec
  intercepted `**/api/v1/chat/completions`, but the chat frontend posts to
  `/api/v2/chat/completions` (`resources/views/chat.blade.php:823`). The mock now
  matches `v2`, so the suite exercises the real SSE contract instead of a live
  LLM response (`tests/e2e/tests/chat-markdown-rendering.spec.ts:30`).
- **Tool loop prevention for deterministic job intents.** When
  `tryDeterministicJobPostResponse` returns null for a job-related intent
  (`job_count`, `job_latest`, `job_description`, `active_jobs`, etc.), the
  tool-calling path (`completeWithTools` / `completeWithToolsStreaming`) now
  falls back to a plain provider completion without tools instead of entering a
  `vector_search` loop that exhausts the round budget and returns
  "Tool execution exceeded the configured maximum number of rounds." Added
  `isJobIntent()` guard and   `completeWithoutToolsTurn()` /
  `completeWithoutToolsTurnStreaming()` helpers
  (`app/Modules/Chat/Services/ChatQueryService.php`).
- **Streaming tool privacy.** Streaming tool arguments and results are
  sanitized before they reach the client or the model; raw argument/result
  values are redacted rather than truncated in observability
  (`app/Modules/Chat/Services/ChatQueryService.php:1352`,
  `app/Modules/Chat/Services/ToolSanitizer.php:18`,
  `app/Modules/Chat/Services/ChatObservability.php:100`).
- **Empty tool arguments validate as objects.** Opis now receives `{}` for an
  empty argument array instead of `[]`, so tools with no required properties
  can execute and reach authorization checks
  (`app/Modules/Chat/Tools/ToolSchemaValidator.php:33`).
- **Explicit tool_choice is honored.** The greeting/chit-chat no-tool bypass is
  skipped when `tool_choice=required`, so a caller cannot be silently served a
  plain answer after requesting a tool
  (`app/Modules/Chat/Services/ChatQueryService.php:122`).
- **Tool execution errors are sanitized.** Generic tool failures return a
  stable `tool_execution_failed` identifier to the client while the full
  exception and stack trace are logged server-side
  (`app/Modules/Chat/Services/ChatQueryService.php:312`).

### Added

- **Master layout with env-driven debug widget and Clarity**: Added a single shared layout so every page can enable/disable external scripts centrally. `DEBUG_WIDGET_ENABLED`, `CLARITY_ENABLED`, and `CLARITY_PROJECT_ID` control the debug widget and Microsoft Clarity without editing Blade code; defaults are documented in `.env.example`. Files: [layouts/app.blade.php](resources/views/layouts/app.blade.php), [config/app.php](config/app.php), [.env.example](.env.example).

- **BDD Test Suite (TASK-078)**: Implemented all 91 BDD step definitions in `FeatureContext.php` wiring existing services (`JobVisionCrawler`, `NLPExtractionPipeline`, `ScreeningOrchestrator`, `GenericScreeningEngine`, `ShortlistGenerator`, 7 screening rules) covering 27 Behat scenarios. Files: [FeatureContext.php](tests/Feature/FeatureContext.php).
- **BDD Feature Files (TASK-060)**: Added comprehensive BDD feature files for 0.req AI talent analysis and 0-2.req HPHT screening. Files: [*.feature](tests/Feature/*.feature).
- **ShortlistGenerator Service (TASK-038)**: Implemented `ShortlistGenerator` service with BDD tests for candidate ranking and shortlist generation. Files: [ShortlistGenerator.php](app/Services/Screening/ShortlistGenerator.php).
- **CrawlerOrchestrator.importCandidates (TASK-037)**: Implemented candidate import orchestration with BDD tests. Files: [CrawlerOrchestrator.php](app/Services/Talent/Crawlers/CrawlerOrchestrator.php).
- **ScreeningOrchestrator.screenJobPost (TASK-036)**: Implemented job post screening orchestration with BDD test. Files: [ScreeningOrchestrator.php](app/Services/Screening/ScreeningOrchestrator.php).
- **ATS Module Structure (TASK-029)**: Created ATS module with `ATSController`, Models, Orchestrators, and BDD tests. Files: [ATS Module](app/Modules/ATS/).
- **JobVision Polling Commands**: Added scheduled commands to `Kernel.php` for job posts (5min) and candidates (10min) collection. Files: [Kernel.php](app/Console/Kernel.php).
- **SSE Streaming Progress Indicators (TASK-055)**: Implemented Server-Sent Events streaming for real-time progress updates. Files: [SSE Implementation](app/Modules/Chat/).
- **User Profile Page & Hamburger Menu**: Added user profile page with shared hamburger menu and version modal access. Files: [Profile Page](resources/views/profile.blade.php), [Hamburger Menu](resources/views/components/hamburger-menu.blade.php).
- **Authenticated Profile API Endpoints**: Added API endpoints for authenticated user profile management. Files: [ProfileController.php](app/Modules/Auth/Http/Controllers/ProfileController.php).
- **App Version Endpoint**: Added `/api/v1/version` endpoint derived from git history with version badge UI. Files: [VersionController.php](app/Http/Controllers/VersionController.php).
- **Chat Authentication Modal**: Implemented OTP-based login modal with phone input, code submission, and Enter key support. Files: [ChatAuthModal.vue](resources/js/components/ChatAuthModal.vue).
- **LinkedIn SDUI Extraction Pipeline (Phases 1-4)**: Added shared interfaces (`SearchClientInterface`, `SearchResultRepositoryInterface`, `NormalizerInterface`), `AliasChainTrait`, `LinkedInSDUIClient` (POST + SSE parsing), `LinkedInResponseNormalizer`, `LinkedInCollectionService`, and `linkedin:collect` console command. Configuration in `config/services.php` with env-driven credentials. Files: [LinkedIn Services](app/Services/Talent/Crawlers/LinkedIn/).
- **Offline LinkedIn Profile JSON Preview Adapter**: Added non-persistent adapter with field provenance and synthetic tests. Files: [LinkedInProfileJsonAdapter.php](app/Services/Talent/Imports/LinkedInProfileJsonAdapter.php).
- **Playwright E2E Coverage**: Added behavioral tests for chat Markdown formatting, unsafe HTML/URL sanitization, and escaped-text fallbacks. Files: [chat-markdown-rendering.spec.ts](tests/e2e/tests/chat-markdown-rendering.spec.ts).
- **Dashboard Improvements**: Show recent chat conversations on dashboard. Files: [DashboardController.php](app/Http/Controllers/DashboardController.php).
- **JobVision Collection Progress**: Show progress indicator when collection run is in progress or request times out. Files: [JobVisionProgress.vue](resources/js/components/JobVisionProgress.vue).

### Fixed

- **All pages returned HTTP 500 after extracting the master layout**: `layouts/app.blade.php` called `@vite` unconditionally, but this environment has no `public/build/manifest.json` and no `public/hot` (and no Node/npm to build). Root cause: the previous views were self-contained with inline CSS and never required a Vite build, so the new layout introduced a hard dependency on compiled assets. Guarded `@vite` with a manifest/hot check and switched the layout to `@yield('title')`/`@yield('content')` so child sections are honoured. Files: [layouts/app.blade.php](resources/views/layouts/app.blade.php).

- **Chat Markdown displayed as plain text when the CDN was unreachable**: Assistant replies appeared with literal Markdown syntax (`##`, `**`, `-`) instead of formatted headings, lists, and links. Root cause: `chat.blade.php`, `chat-history.blade.php`, and `public/chat.html` loaded `marked` and DOMPurify from `cdn.jsdelivr.net`; when the CDN was blocked or unavailable from the client browser, the defensive renderer intentionally fell back to escaped plain text. Vendored `marked` v15.0.12 and DOMPurify 3.1.7 under `public/js/vendor/`, updated all three chat surfaces to load the local copies, and updated the E2E fallback test to abort the local script URLs. Files: [chat.blade.php:13-14](resources/views/chat.blade.php), [chat-history.blade.php:7-8](resources/views/chat-history.blade.php), [chat.html:7-8](public/chat.html), [chat-markdown-rendering.spec.ts:61-64](tests/e2e/tests/chat-markdown-rendering.spec.ts).

- **Chat `last_sync_at` crash on max(updated_at)**: `POST /api/v1/chat/completions`/chat sync metadata path failed with `Error: Call to a member function toIso8601String() on string` at `ChatController:414` when `Candidate::max('updated_at')` or `JobPost::max('updated_at')` returned a plain string (or non-Carbon value) instead of a `Carbon` instance. This caused the endpoint to 500 while building the `last_sync_at` field. Root cause: aggregate `max()` results are not guaranteed to be cast to model date objects, so calling `toIso8601String()` directly on the value was unsafe. Fixed by parsing the max timestamp through `Illuminate\Support\Carbon::parse(...)` before formatting, preserving `null` when no sync timestamp exists. Files: [ChatController.php:414](app/Modules/Chat/Http/Controllers/ChatController.php).
- **App Version Endpoint 401/HTML Response**: `/api/v1/app/version` required `auth:sanctum` authentication, causing unauthenticated requests to receive an HTML redirect (login page) instead of JSON. This triggered `Uncaught SyntaxError: Unexpected token '<'` in the frontend when `fetch().json()` tried to parse the HTML response. Moved the endpoint outside the `auth:sanctum` middleware group to make version info publicly accessible. Files: [routes/ui/api.php:151-154](routes/ui/api.php).
- **Frontend auth state not restored on page load after Docker restart**: The chat page's `checkAuth()` (which restores UI state from the stored `sima_chat_token` in `localStorage`) was only invoked after OTP verification, logout, or a 401 error — never on initial page load. After a Docker restart the token remained valid in `localStorage` (chat worked), but the UI stayed in the logged-out state (login button visible, input disabled). Added a `checkAuth()` call at the end of the chat page's inline script so the UI restores its authenticated state on every load. Files: [chat.blade.php](resources/views/chat.blade.php).
- **OTP Login Enforcement (9e2c3de)**: Enforced OTP login on all pages, fixed bypass vulnerability.
- **tempnam() Warning in Docker (5c0a8be)**: Fixed temporary file creation warning in containerized environments.
- **SQLite NOT NULL Constraints (4dbb974)**: Fixed float/decimal column constraints — changed float to decimal with nullable defaults; string columns for FKs instead of UUID; removed foreign constraints from `candidate_assessments` migration; `AssessmentSchedulingService` score defaults to 0 for SQLite compatibility. Files: [Migrations](database/migrations/), [AssessmentSchedulingService.php](app/Services/Assessment/AssessmentSchedulingService.php).
- **Candidate Name Leakage (6a2e3b4, e833796)**: Suppressed candidate personal data in chat responses and candidates tool responses. Files: [SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php), [CandidatesTool.php](app/Modules/Chat/Tools/CandidatesTool.php).
- **Duplicate Route Registrations (5cddb3e)**: Removed duplicate routes breaking route cache. Files: [routes/*.php](routes/).
- **Sticky Footer (5e60c0f)**: Fixed footer positioning at bottom of chat page. Files: [chat.css](public/css/chat.css).
- **CORS Config (2c34753)**: Added CORS configuration for debug.adlr.ir widget integration. Files: [cors.php](config/cors.php).
- **Accessible Copy Buttons (5571f82, 40cb9ae)**: Added copy buttons for public chat and assistant messages. Files: [chat.html](public/chat.html), [ChatMessage.vue](resources/js/components/ChatMessage.vue).
- **CDN Pinning & Markdown Fallback (02b7b8e, 1fdd470)**: Pinned CDN versions and added defensive `renderMarkdown` fallback. Files: [chat.html](public/chat.html), [chat.md](public/chat.md).
- **JS const->let Fix (5ad798e)**: Fixed `emptyEl` variable and candidate pipeline direct candidate IDs support. Files: [chat.js](public/js/chat.js).
- **mimo-adapter Submodule (2d22194, 2ff6545)**: Updated submodule URL to bare repo; added mimo-adapter as git submodule. Files: [.gitmodules](.gitmodules).
- **RateLimiter Cache in Tests (caf63d8)**: Cleared RateLimiter cache store in `setUp` to resolve SSE streaming 500. Files: [TestCase.php](tests/TestCase.php).
- **OTP Dev Mode (433f35c)**: Accept dev OTP code 123456 without requiring valid cached OTP. Files: [OtpService.php](app/Modules/Auth/Services/OtpService.php).
- **Persistent Storage Volumes (501b006)**: Added persistent storage volumes and bumped mimo-adapter submodule. Files: [docker-compose.yml](docker-compose.yml).
- **False PII Rejection on Normal Numeric Chat Content**: Dropped `/[0-9]{13,19}/` from `SecurityModerator::PII_PATTERNS`. This generic long-digit pattern rejected ordinary numeric text (phone prefixes, padded counts, hash-like sequences) as `pii_detected`; Iranian mobile numbers (`(\+?98|0)?9\d{9}`) remain correctly caught. Files: [SecurityModerator.php](app/Modules/Chat/Services/SecurityModerator.php:35).

- **verify-otp returned 500 HTML instead of JSON on cache/DB failure**: `MobileAuthController::verifyOtp` caught the cache exception and swallowed it (`\Log::debug`), then continued execution past the try/catch to `User::where(...)->first()`, which threw uncaught and produced a 500; even in non-error cases a failed OTP would silently authenticate the user. Wrapped the whole method in `try/catch`, returning a clean JSON `500` `server_error` response on any `\Throwable` so clients always receive JSON instead of HTML and users are never authenticated after an exception. Restored env-aware dev-mode check (`app()->environment('local', 'development')`) in `isLocalDevOtpEnabled()` so dev OTP codes are rejected outside local/development. Files: [MobileAuthController.php:59-150](app/Modules/MobileAuth/Controllers/MobileAuthController.php).

- **Added regression test for verify-otp cache failure**: `verifyOtp_returns_json_server_error_when_cache_throws` asserts that when `cache()->get()` throws (simulating the DB/cache outage), the endpoint returns JSON `500` with `server_error` and no token, instead of an uncaught 500 HTML or silent authentication. Files: [MobileAuthControllerTest.php:198-220](tests/Unit/MobileAuthControllerTest.php).

### Changed

- **All Blade views extend the master layout**: `chat`, `chat-history`, `dashboard`, `profile`, `hr/candidates`, and `welcome` now use `@extends('layouts.app')` with `@section('title')`, `@section('content')`, and `@push('styles'|'scripts')`, removing duplicated `<head>`/`<body>` markup and centralizing the debug/clarity toggles. Files: [chat.blade.php](resources/views/chat.blade.php), [chat-history.blade.php](resources/views/chat-history.blade.php), [dashboard.blade.php](resources/views/dashboard.blade.php), [profile.blade.php](resources/views/profile.blade.php), [hr/candidates.blade.php](resources/views/hr/candidates.blade.php), [welcome.blade.php](resources/views/welcome.blade.php).

- **Authentication UI Overhaul**: Hid login button, showed hamburger menu after auth, routed login links to chat auth modal via query flag, showed login toast, guarded missing logout listener. Files: [Layout Components](resources/views/layouts/).
- **Hamburger Top Menu**: Applied to chat, chat history, and dashboard pages with profile and version access. Files: [Hamburger Menu](resources/views/components/hamburger-menu.blade.php).
- **Chat Footer**: Kept footer fixed at bottom of viewport. Files: [chat.css](public/css/chat.css).
- **Phone Input UX**: Added 0-prefixed placeholder, submit on Enter, focus after sending code. Files: [ChatAuthModal.vue](resources/js/components/ChatAuthModal.vue).
- **Chat Auth Prompt**: Made a modal overlay. Files: [ChatAuthModal.vue](resources/js/components/ChatAuthModal.vue).
- **Dev Environment Docker Compose (f8d0203, bb1d383)**: Updated for dev stack with sima-dev-db host and sima database. Files: [docker-compose.yml](docker-compose.yml).
- **README Overhaul**: Replaced Laravel starter README with ســـیــمـا-specific product, architecture, development, API, and testing guidance. Files: [README.md](README.md).
- **PII Patterns (SecurityModerator)**: Dropped `/[0-9]{13,19}/` from patterns to fix false PII rejection on normal numeric content; Iranian mobile numbers still caught correctly. Files: [SecurityModerator.php:35](app/Modules/Chat/Services/SecurityModerator.php:35).

### Security

- **Markdown fallback escaping was a no-op (XSS).** When `marked`/`DOMPurify`
  failed to load, `renderMarkdown()` "escaped" text with a character map whose
  values were the literal characters (`'<'` → `'<'`), so raw assistant HTML
  (including `<img onerror>`, `<iframe>`, `<script>`) was injected via
  `innerHTML`. The map now emits real HTML entities (`&lt;`, `&gt;`, `&amp;`,
  `&quot;`, `&#39;`), so the fallback renders inert, visible text — closing the
  injection path the e2e fallback tests assert against
  (`resources/views/chat.blade.php:1347`, `:1352`).
- **OTP Bypass Fix (9e2c3de)**: Enforced OTP login on all pages, fixed authentication bypass vulnerability.
- **PII Detection Hardening**: Restricted numeric patterns to prevent false positives while maintaining credit-card-like detection.
- **Candidate-name queries no longer blocked by FAQ or hardcoded privacy rule.** Removed 12 static candidate-name refusal entries and the Persian name-query regex from `FaqFallback` (`app/Modules/Chat/Services/FaqFallback.php`). Replaced the hardcoded "Never reveal or fabricate candidate names" privacy rule in `PromptBuilder::formatContext()` (`app/Modules/Chat/Services/PromptBuilder.php:74`) and `PromptSeeder` base persona (`database/seeders/PromptSeeder.php:37`) with a configurable `candidate_names_enabled` guardrail flag (`config/chat.php:238`, `app/Modules/Chat/Services/GuardrailSettingsManager.php:50`). Default is `false` (names hidden); admins can enable names for HR/users via `/admin/guardrails` or the `chat_guardrail_settings` table.

### Changed

- **Topics are now DB-backed via TopicRegistry.** `TopicRegistry::all()` and `::get()` load enabled topics from the `topics` table, normalizing rows to the config shape (label, description, icon, collections, allowed_tools, examples, prompt slugs), falling back to `config/topics.php` when the table is empty or missing (`app/Modules/Chat/Services/TopicRegistry.php`). The first-page chat dropdown (`resources/views/chat.blade.php:904`) and `/chat/{chat?}` route (`routes/web.php:22`) now render from `TopicRegistry` instead of `config('topics.topics')`, so topics created with `topics:create` appear immediately.
- **`CreateTopicCommand` persists all topic metadata.** Stores `collections`, `allowed_tools`, `examples`, `prompt_base_slug`, and `prompt_classifier_slug` as JSON columns in the `topics` table instead of only printing a config snippet (`app/Console/Commands/CreateTopicCommand.php`). Removed the config-slug uniqueness rejection — DB-created topics can share slugs with config topics.
- **Intent collection resolution is topic-aware.** `ChatQueryService` now resolves the RAG collection from `TopicRegistry` (topic's `default_collection`) instead of the hardcoded `IntentParser::$intentCollections` / `LLMClassifier::$intentCollections` maps (`app/Modules/Chat/Services/ChatQueryService.php`). Topic metadata migration adds `collections`, `allowed_tools`, `examples`, `prompt_base_slug`, `prompt_classifier_slug` columns (`database/migrations/2026_11_22_000000_add_metadata_to_topics_table.php`).

## [1.0.1] - 2026-10-27

### Added

- Initial Laravel 13 / PHP 8.3 application setup with ســـیــمـا (Integrated Talent Acquisition, ATS, and Performance Management SaaS) platform.

### Security

- Initial production deployment with modular-mimo-adapter OpenRouter proxy integration.
### Added
- **In-app HR form assignment system (core).** Added database-backed form/task assignments for HR/manager distribution and employee completion without email. New migrations create `notifications` (if missing) and `form_assignments`, `form_submissions`, and `form_assignment_files` tables with UUID primary keys, soft deletes, assignment scopes, submission status tracking, reviewer metadata, and file upload records (`database/migrations/2026_11_18_100000_create_notifications_table.php`, `2026_11_18_100100_create_form_assignments_table.php`, `2026_11_18_100200_create_form_submissions_table.php`, `2026_11_18_100300_create_form_assignment_files_table.php`). Implemented `FormAssignment`, `FormSubmission`, and `FormAssignmentFile` models with relationships/casts; `FormAssignmentService`, `FormSubmissionService`, and `FormNotificationService` for assignment resolution (user/department/role), draft/submit/validation, checklist file uploads, review actions, and database notifications; and HR database notifications (`FormAssignmentNotification`, `FormReminderNotification`, `FormSubmissionReceivedNotification`, `FormReviewResultNotification`) extending `BaseNotification` with similarity-based deduplication. Exposed v1 API endpoints for HR form assignment management/review and employee self-service (`/api/v1/hr/form-assignments*`, `/api/v1/hr/form-submissions/*`, `/api/v1/my-forms*`) and registered services in `HRServiceProvider`. Why: replace ad-hoc email distribution with trackable, reviewable in-platform form workflows and lay groundwork for optional ProcessMaker integration.
