# Tools Roadmap

## Filter collection by field tool (`filter_collection`)

### Goal

Add a new LLM-callable tool `filter_collection` that filters a user-chosen knowledge collection by a specific field = value, returning matching rows. Currently no generic field-filter tool exists — `vector_search`/`hybrid_search` do semantic search with optional metadata filters, and `retrieve_context` does RAG, but neither supports direct `field = value` filtering over a collection's source data.

### Context (from codebase)

- Collections are declared in `config/collections.php` with `source_type` (`table` | `files`), `source_table`, `source_dir`, `text_columns`, `display_columns`, `label_column`, `doc_type`, `enabled`.
- `CollectionRegistry` (`app/Modules/Chat/Rag/CollectionRegistry.php`) merges config with DB `collections` table overrides; `has()`/`get()` resolve a collection by name.
- `table` collections back real DB tables (`job_posts`, `candidates`, `departments`, `users`); `files` collections are indexed into `document_chunks` with a JSON `metadata` column.
- Tools live in `app/Modules/Chat/Tools/` and implement `ToolInterface` via `ToolTrait`. Registered in `ChatServiceProvider` (singleton `ToolRegistry`) or via `TalentDomainProvider::registerTools()`.
- Tool execution is gated by topic `allowed_tools` in `config/topics.php` (e.g. `recruitment` line 14 includes `retrieve_context`, `vector_search`, `hybrid_search`, `candidates`, `screen_candidate`, `render_dynamic_ui`).
- Error envelope convention (from `ScreenCandidateTool`): `['success' => false, 'error' => '...']`; success returns domain-specific keys.

### Design decisions

| Decision | Value | Rationale |
|----------|-------|-----------|
| Tool name | `filter_collection` | Matches existing kebab-case naming (`screen_candidate`, `render_dynamic_ui`, `vector_search`). |
| Domain | `search` | Same as `vector_search`/`hybrid_search`; collection-agnostic, not talent-specific. |
| Registration | `ChatServiceProvider` singleton `ToolRegistry` | General/search tool, not domain-owned; register alongside `VectorSearchTool`/`HybridSearchTool`. |
| Source support | `table` collections only | `files` collections hold unstructured text indexed into `document_chunks`; there is no structured "field" to filter on. Return a clear error directing the LLM to `vector_search`/`hybrid_search` instead. |
| Supported operators | `eq` (default), `neq`, `like`, `ilike`, `in`, `gt`, `gte`, `lt`, `lte`, `is_null`, `is_not_null` | Covers common filtering needs; maps cleanly to Laravel query builder. |
| Default operator | `eq` | Most common use case. |
| Default limit | 10, max 100 | Prevents runaway result sets; consistent with `top_k` limits in search tools. |
| Field allowlist | `display_columns` + `text_columns` + `id` from collection config | Prevents exposing sensitive/internal columns not meant for chat. |
| Return shape | `['success' => true, 'collection' => ..., 'field' => ..., 'operator' => ..., 'value' => ..., 'total' => N, 'results' => [...], 'search_stats' => [...]]` | Mirrors `vector_search` shape; `success`/`error` envelope for failures. |
| Topic allowlist | Add `filter_collection` to `recruitment` topic `allowed_tools` | Recruitment is the topic that uses candidate/job collections; other topics can opt in later. |

### Tasks

1. **Create `app/Modules/Chat/Tools/FilterCollectionTool.php`**
   - Implements `ToolInterface`, uses `ToolTrait`.
   - `name()` returns `'filter_collection'`; `domain()` returns `'search'`; `isWrite()` returns `false`.
   - `definition()` with parameters: `collection` (string, required), `field` (string, required), `value` (string, required), `operator` (string, enum, default `eq`), `limit` (integer, 1-100, default 10), `columns` (array of strings, optional).
   - `__invoke()`:
     a. Validate collection exists via `CollectionRegistryInterface::has()`; return error with available collections if not.
     b. Resolve collection config via `get()`; determine `source_type`.
     c. If `source_type !== 'table'`, return error directing LLM to `vector_search`/`hybrid_search`.
     d. Validate `field` against allowlist (`display_columns` + `text_columns` + `id`); return error if not allowed.
     e. Build `DB::table($sourceTable)` query, apply operator-specific where clause, select columns, limit, get results.
     f. Return `['success' => true, ..., 'results' => [...], 'total' => N, 'search_stats' => [...]];` on success; `['success' => false, 'error' => '...']` on failure.
   - Inject `CollectionRegistryInterface` via constructor.

2. **Register tool in `app/Providers/ChatServiceProvider.php`**
   - In the `ToolRegistry` singleton boot, add `$registry->registerTool(new FilterCollectionTool($app->make(CollectionRegistryInterface::class)));` alongside `VectorSearchTool`/`HybridSearchTool` registration.

3. **Add to topic allowlist in `config/topics.php`**
   - Add `'filter_collection'` to `recruitment` topic's `allowed_tools` array (line 14).

4. **Add unit tests** (`tests/Unit/ChatTools/FilterCollectionToolTest.php`)
   - Invalid collection → error.
   - Disallowed field → error.
   - Non-table (`files`) collection → error directing to vector_search/hybrid_search.
   - `table` collection (`candidates`) with `eq` operator → returns matching rows.
   - `table` collection with `like` operator → returns matching rows.
   - Limit enforcement (max 100).
   - Missing required args → error.

5. **Run existing chat tool tests** to confirm no regressions (`ToolCallingSpecTest`, `ChatAllowedToolsFallbackTest`).

6. **Update `CHANGELOG.md`** with a `[Unreleased] ### Added` entry.

### Risks

- **SQL injection via field name**: Mitigated by field allowlist against collection config columns; field is never interpolated raw into SQL.
- **SQLite vs Postgres JSON operators**: Not applicable since `files` collections are unsupported; only `table` sources use standard `where()` clauses.
- **Large result sets**: Limit capped at 100; `columns` selection avoids loading unnecessary fields.
- **Operator-value type mismatch**: `gt`/`gte`/`lt`/`lte` assume comparable column types; document expected usage in tool description.

### Validation

- `make test tests/Unit/ChatTools/FilterCollectionToolTest.php` — all new tests pass.
- `make test tests/Feature/ChatTools/ToolCallingSpecTest.php` — no regressions.
- `php -l` clean on new and modified files.

### Open questions (defer to implementation agent)

- None blocking. Source support (table-only), field allowlist, operators, and return shape are decided above.
