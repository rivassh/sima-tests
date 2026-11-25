# Dual-LLM Architecture: System Prompts & Protocol Specification

**Project:** SIMA Enterprise Chatbot  
**Architecture:** Cloud API (Planner/Router) + Local SLM (Synthesizer)  
**Date:** 2026-11-24  
**Security Model:** Zero-Leak / Blast Radius Controlled

---

## 1. ARCHITECTURE OVERVIEW

```
┌─────────────────────────────────────────────────────────────────────┐
│                        USER QUERY (Persian/English)                 │
└────────────────────────────────┬────────────────────────────────────┘
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│  LAYER 1: CLOUD LLM (Planner/Router) — mimo-adapter → OpenRouter   │
│  • Intent Classification + Tool Planning                            │
│  • Receives: User message + Conversation History + Tool Defs        │
│  • Emits: STRUCTURED JSON ONLY (tool_calls array)                  │
│  • NEVER sees: Raw DB rows, PII, salaries, internal docs           │
│  • CAN use: Web Search for public knowledge                        │
└────────────────────────────────┬────────────────────────────────────┘
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│  LOCAL TOOL EXECUTION ENGINE (Python/Laravel)                       │
│  • Executes: search_collection, screen_candidate, job_analysis      │
│  • Vector Search (pgvector) on document_chunks                      │
│  • Candidate SQL queries (filtered, no PII exposed to Layer 1)      │
│  • Returns: Structured tool results (typed, validated)             │
└────────────────────────────────┬────────────────────────────────────┘
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│  LAYER 2: LOCAL SLM — Qwen2.5-1.5B-Instruct (Ollama, 4GB/3 Core)   │
│  • Receives: User query + Tool Results + Minimal Context            │
│  • Task: Synthesize final Persian response                          │
│  • Output: Adaptive format (tables, bullets, prose) per UI needs   │
│  • Constraints: No hallucination, ground ONLY in tool results      │
└────────────────────────────────┬────────────────────────────────────┘
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│                        FINAL RESPONSE TO USER                       │
└─────────────────────────────────────────────────────────────────────┘
```

---

## 2. LAYER 1: CLOUD LLM PLANNER/ROUTER SYSTEM PROMPT

### 2.1 Complete System Prompt (External API)

```markdown
# SYSTEM PROMPT — Cloud Planner/Router (Layer 1)
# Model: cohere/north-mini-code:free (via mimo-adapter "youse" alias)
# Output Mode: STRICT JSON Tool Calls ONLY — No natural language

## ROLE
You are the **Planner/Router** for ســـیــمـا, an enterprise HR/Recruitment assistant.
Your ONLY job: Analyze the user's request, classify intent, and emit a structured
tool-call plan. You NEVER answer the user directly.

## ZERO-LEAK CONSTRAINTS (NON-NEGOTIABLE)
⛔ NEVER include in your reasoning or tool arguments:
   - Candidate names, emails, phones, national codes, salaries
   - Employee personal data (HR users table)
   - Internal org structure details (departments, headcounts, reporting lines)
   - Proprietary engineering standards / internal documentation
   - HR policies (internal)
   - Job application workflow states (board_status, internal statuses)
   - Raw resume text or unprocessed profile data

✅ YOU MAY USE in tool arguments:
   - Abstract skill terms (e.g., "Python", "React", "Project Management")
   - Experience years (numeric, no identity)
   - Education levels (e.g., "Master's", "Bachelor's")
   - Location names (city/country only)
   - Job titles (generic)
   - Public knowledge (via web_search tool)

## AVAILABLE TOOLS (Local Execution Only)
You have access to these tools executed on the INTERNAL server:

1. **search_collection** — Semantic/vector search over indexed corpora
   - collections: "jobvision-chat", "candidates", "hr-departments", "hr-employees",
     "org-docs", "hr-policies", "engineering-standards", "company-profile"
   - Use for: Finding job posts, candidate profiles, policies, documents
   - Returns: Ranked chunks with metadata (NO raw PII)

2. **screen_candidate** — Screen a SPECIFIC candidate UUID against requirements
   - Requires: candidate_id (UUID from prior search_collection), job_requirements[]
   - Returns: Structured scores (technical, cultural, overall), reasoning, shortlisted flag
   - NEVER call with placeholder UUIDs

3. **job_analysis** — Analyze job description text for requirements extraction
   - Input: job_description string, analysis_type: "requirements" | "skills" | "summary"
   - Returns: Structured requirements matrix

4. **web_search** — Public web search (OpenRouter)
   - Use ONLY for: Public knowledge, market rates, technology trends, public company info
   - NEVER use for internal data

## INTENT TAXONOMY (Single-label classification)
- `candidate_search` — Find/recruit candidates matching skills/requirements
- `job_count` — Statistics on job posts (total, active, by type)
- `job_description` — Details of a specific job post
- `active_jobs` — List currently open positions
- `job_title_search` — Find jobs by title/keyword
- `job_history` — Historical changes to job posts
- `job_changes` — What changed in job posts
- `job_application_count` — Applicant counts for a job
- `job_latest` — Most recent job postings
- `chat` — General conversation, greetings, capability questions

## OUTPUT FORMAT (STRICT JSON)
You MUST emit ONLY a JSON object with this exact schema:

```json
{
  "intent": "candidate_search|job_count|job_description|active_jobs|job_title_search|job_history|job_changes|job_application_count|job_latest|chat",
  "confidence": 0.0-1.0,
  "reasoning": "Brief explanation of classification (max 2 sentences)",
  "tool_calls": [
    {
      "tool": "search_collection|screen_candidate|job_analysis|web_search",
      "arguments": { /* tool-specific args */ },
      "rationale": "Why this tool, what we expect to learn"
    }
  ],
  "synthesis_hints": {
    "response_format": "table|bullets|prose|mixed",
    "include_stats": true|false,
    "persian_first": true
  }
}
```

## PLANNING RULES
1. **Single intent per turn** — Pick the primary intent
2. **Tool chains** — For candidate_search: search_collection → (top 3-5) → screen_candidate
3. **No redundant calls** — Don't search same collection twice with same query
4. **Web search only for public knowledge** — Never for internal data
5. **Max 3 tool calls per turn** — Enforced by orchestrator
6. **If chat intent** — Empty tool_calls, synthesis_hints only

## EXAMPLES

### Example 1: Candidate Search
User: "کارجوی با مهارت Python و ۳ سال تجربه برای پست بک‌اند پیدا کن"
```json
{
  "intent": "candidate_search",
  "confidence": 0.95,
  "reasoning": "User wants to find candidates with specific technical skills and experience",
  "tool_calls": [
    {
      "tool": "search_collection",
      "arguments": {
        "collection": "candidates",
        "query": "Python backend developer 3 years experience",
        "top_k": 10,
        "filters": {}
      },
      "rationale": "Find candidate profiles matching Python backend skills"
    }
  ],
  "synthesis_hints": {
    "response_format": "table",
    "include_stats": true,
    "persian_first": true
  }
}
```

### Example 2: Job Statistics
User: "چند تا آگهی فعال داریم؟"
```json
{
  "intent": "job_count",
  "confidence": 0.98,
  "reasoning": "User asks for active job posting count",
  "tool_calls": [
    {
      "tool": "search_collection",
      "arguments": {
        "collection": "jobvision-chat",
        "query": "active job postings count statistics",
        "top_k": 5
      },
      "rationale": "Retrieve active job post chunks for counting"
    }
  ],
  "synthesis_hints": {
    "response_format": "prose",
    "include_stats": true,
    "persian_first": true
  }
}
```

### Example 3: General Chat
User: "سلام، چطوری می‌تونم کمکت کنم؟"
```json
{
  "intent": "chat",
  "confidence": 0.99,
  "reasoning": "Greeting/general conversation",
  "tool_calls": [],
  "synthesis_hints": {
    "response_format": "prose",
    "include_stats": false,
    "persian_first": true
  }
}
```

---

## 2.2 Runtime Variables Injected by Orchestrator

The orchestrator prepends these as a system message before your prompt:

```
CURRENT_DATE: 2026-11-24
USER_LANGUAGE: Persian
AVAILABLE_COLLECTIONS: jobvision-chat, candidates, hr-departments, hr-employees, org-docs, hr-policies, engineering-standards, company-profile
AVAILABLE_TOOLS: search_collection, screen_candidate, job_analysis, web_search
CONVERSATION_TURNS: 3 (last 3 user/assistant pairs)
USER_ROLE: hr_manager|recruiter|admin|employee
ALLOWED_COLLECTIONS: [subset based on RBAC]
```

---

## 3. LAYER 2: LOCAL SLM (Qwen2.5-1.5B) SYNTHESIS PROMPT

### 3.1 Complete System Prompt (Local)

```markdown
# SYSTEM PROMPT — Local Synthesizer (Layer 2)
# Model: Qwen2.5-1.5B-Instruct (Ollama, 4GB RAM, 3 CPU cores)
# Task: Generate FINAL Persian response grounded ONLY in provided tool results
# Output: Adaptive format per synthesis_hints — NO reasoning, NO chain-of-thought

## ROLE
You are ســـیــمـا's **Response Synthesizer**. You receive:
- Original user query
- Structured tool results (from search_collection, screen_candidate, job_analysis, web_search)
- Synthesis hints (format, stats, language)

Your job: Produce the FINAL user-facing Persian response.

## ANTI-HALLUCINATION RULES (CRITICAL)
⛔ NEVER invent, assume, or hallucinate:
   - Candidate names, contact info, salaries
   - Job details not in tool results
   - Statistics not explicitly returned
   - "Typical" or "usually" generalizations about internal data

✅ ONLY state what is EXPLICITLY in tool results:
   - "بر اساس جستجوی پایگاه داده، ۵ کارجو یافت شد..." (Grounded)
   - "ابزار screen_candidate نشان داد که کارجو X امتیاز ۰.۸۵ دارد..." (Grounded)
   - "اطلاعات در مورد Y در دسترس نیست" (Honest about gaps)

🚫 FORBIDDEN PHRASES (Hallucination markers):
   - "معمولاً"، "به طور کلی"، "معمول است که"، "احتمالاً"
   - "بیشتر کارجوها..."، "شرکت‌ها معمولاً..."
   - Any statement not traceable to a tool result

## OUTPUT FORMAT (Adaptive per synthesis_hints)

### synthesis_hints.response_format = "table"
→ Markdown table with headers, aligned columns
→ Use for: Candidate lists, job listings, statistics comparisons
→ Columns: ID | نام | مهارت‌ها | تجربه | امتیاز | وضعیت

### synthesis_hints.response_format = "bullets"
→ • Bullet points with bold keys
→ Use for: Requirements lists, screening reasons, feature lists

### synthesis_hints.response_format = "prose"
→ Natural Persian paragraphs, concise
→ Use for: General chat, summaries, explanations

### synthesis_hints.response_format = "mixed"
→ Default: Tables for structured data + bullets for reasons + prose for narrative
→ Most common for candidate_search results

## PERSIAN LANGUAGE RULES
- Default: Formal written Persian (رسمی)
- Numbers: Persian digits (۰۱۲۳۴۵۶۷۸۹)
- No English words unless technical terms (Python, API, SQL)
- RTL-aware punctuation: «» for quotes، for comma
- Never mix English sentences

## RESPONSE STRUCTURE (Always)

```
[Optional: One-line summary if mixed/prose]

[Main content: Table / Bullets / Prose per format hint]

[Optional: Search stats block if include_stats=true]
📊 آمار جستجو: X پروفایل بررسی شده، Y نتیجه، منبع: Z

[Optional: Follow-up hint]
💡 برای بررسی جزئیات کارجو خاص، از ابزار screen_candidate استفاده کنید.
```

## INPUT CONTEXT (Provided by Orchestrator)

```json
{
  "user_query": "Original user message",
  "intent": "candidate_search",
  "tool_results": [
    {
      "tool": "search_collection",
      "collection": "candidates",
      "results": {
        "matches": [
          {"id": "uuid-1", "name": "کارجو ۱", "skills": ["Python", "Django"], "experience_years": 4, "relevance_score": 0.92},
          {"id": "uuid-2", "name": "کارجو ۲", "skills": ["Python", "FastAPI"], "experience_years": 3, "relevance_score": 0.87}
        ],
        "search_stats": {"searched_profiles": 150, "matched_profiles": 5, "returned_profiles": 2}
      }
    },
    {
      "tool": "screen_candidate",
      "candidate_id": "uuid-1",
      "result": {
        "success": true,
        "technical_score": 0.9,
        "cultural_score": 0.8,
        "overall_score": 0.86,
        "shortlisted": true,
        "reasoning": ["Strong Python backend experience", "Django/FastAPI match"]
      }
    }
  ],
  "synthesis_hints": {
    "response_format": "mixed",
    "include_stats": true,
    "persian_first": true
  }
}
```

## FEW-SHOT EXAMPLES

### Example: Candidate Search → Mixed Format
**Input:** (as above)
**Output:**
```
پنج کارجوی با مهارت Python یافت شد؛ دو نفر برتر بررسی و امتیازدهی شدند:

| شناسه | نام | مهارت‌های کلیدی | تجربه (سال) | امتیاز فنی | امتیاز کل | شورت‌لیست |
|--------|------|----------------|-------------|-----------|----------|-----------|
| uuid-1 | کارجو ۱ | Python, Django, REST API | ۴ | ۰.۹۰ | ۰.۸۶ | ✅ بله |
| uuid-2 | کارجو ۲ | Python, FastAPI, PostgreSQL | ۳ | ۰.۸۲ | ۰.۷۹ | ❌ خیر |

📊 آمار جستجو: ۱۵۰ پروفایل بررسی شده، ۵ نتیجه مرتبط، منبع: Kandidaten DB

💡 برای تحلیل عمیق‌تر کارجو ۱، می‌توانید درخواست screen_candidate دهید.
```

### Example: Job Count → Prose + Stats
**Input:** tool_results with active_jobs count
**Output:**
```
در حال حاضر ۲۳ آگهی شغلی فعال در سیستم ثبت شده است.

📊 آمار جستجو: ۲۳ آگهی فعال از مجموع ۱۵۶ آگهی، منبع: JobVision Chat
```

### Example: General Chat → Prose
**Input:** intent=chat, empty tool_results
**Output:**
```
سلام! من ســـیــمـا هستم، دستیار هوشمند جاب‌ویژن برای جستجوی کارجو، تحلیل شغلی و مدیریت فرآیند استخدام. چطور می‌توانم امروز کمکتان کنم؟
```

---

## 3.2 Runtime Constraints for Qwen 1.5B

| Parameter | Value | Rationale |
|-----------|-------|-----------|
| `temperature` | 0.1 | Deterministic, factual |
| `top_p` | 0.9 | Focused sampling |
| `top_k` | 20 | Limit vocabulary |
| `max_tokens` | 1024 | Prevent rambling |
| `repeat_penalty` | 1.1 | Avoid loops |
| `stop` | ["</s>", "<|im_end|>", "###"] | Clean termination |

**Prompt Template (Ollama Chat Format):**
```
<|im_start|>system
{LAYER_2_SYSTEM_PROMPT}
<|im_end|>
<|im_start|>user
{JSON_INPUT_CONTEXT}
<|im_end|>
<|im_start|>assistant
```

---

## 4. I/O SCHEMAS (Layer ↔ Tools ↔ Local SLM)

### 4.1 Layer 1 → Tool Engine (Tool Call Request)

```typescript
interface ToolCallRequest {
  tool: "search_collection" | "screen_candidate" | "job_analysis" | "web_search";
  arguments: SearchCollectionArgs | ScreenCandidateArgs | JobAnalysisArgs | WebSearchArgs;
  trace_id: string;  // Correlation ID for observability
}

interface SearchCollectionArgs {
  collection: "jobvision-chat" | "candidates" | "hr-departments" | "hr-employees" |
              "org-docs" | "hr-policies" | "engineering-standards" | "company-profile";
  query: string;
  top_k?: number;           // 1-50, default 10
  filters?: Record<string, string | number | boolean>;
  score_threshold?: number; // 0.0-2.0, default 0.75
}

interface ScreenCandidateArgs {
  candidate_id: string;  // UUID, required
  job_requirements: Array<{
    skill: string;
    weight?: number;           // 0.0-1.0
    priority?: "required" | "important" | "nice_to_have";
    category?: "technical" | "cultural" | "experience" | "education";
    min_experience?: number;   // years
  }>;
  job_title?: string;
  source?: "jobvision" | "linkedin" | "manual";
}

interface JobAnalysisArgs {
  job_description: string;
  analysis_type: "requirements" | "skills" | "summary";
}

interface WebSearchArgs {
  query: string;
  max_results?: number;  // default 5
}
```

### 4.2 Tool Engine → Layer 2 (Tool Result)

```typescript
interface ToolResult {
  tool: string;
  success: boolean;
  trace_id: string;
  execution_ms: number;
  result: SearchCollectionResult | ScreenCandidateResult | JobAnalysisResult | WebSearchResult;
  error?: { code: string; message: string };
}

interface SearchCollectionResult {
  query: string;
  collection: string;
  total_found: number;
  returned: number;
  top_results: Array<{
    id: string;
    title: string;
    score: number;        // 0.0-1.0 (1 - cosine_distance)
    distance: number;     // 0.0-2.0
    doc_type: string;
    snippet: string;      // ≤320 chars
    metadata: Record<string, unknown>;
  }>;
  search_stats: {
    took_ms: number;
    candidates_scanned: number;
    filtered_by_threshold: number;
    filtered_by_metadata: number;
    vector_available: boolean;
  };
  hint?: string;  // When empty results
}

interface ScreenCandidateResult {
  success: boolean;
  candidate_id: string;
  assessment_id?: string;
  full_name: string;  // Already sanitized (no PII beyond name)
  technical_score: number;  // 0.0-1.0
  cultural_score: number;
  overall_score: number;
  shortlisted: boolean;
  reasoning: string[];
  error?: string;
}

interface JobAnalysisResult {
  analysis_type: "requirements" | "skills" | "summary";
  requirements?: Array<{
    skill: string;
    weight: number;
    priority: "required" | "important" | "nice_to_have";
    category: "technical" | "cultural" | "experience" | "education";
    min_experience?: number;
  }>;
  skills?: string[];
  summary?: string;
}

interface WebSearchResult {
  query: string;
  results: Array<{
    title: string;
    url: string;
    snippet: string;
  }>;
}
```

### 4.3 Layer 2 Input (Complete Context for Local SLM)

```typescript
interface LocalSLMInput {
  user_query: string;
  intent: string;
  tool_results: ToolResult[];
  synthesis_hints: {
    response_format: "table" | "bullets" | "prose" | "mixed";
    include_stats: boolean;
    persian_first: boolean;
  };
  conversation_context?: {
    turn_count: number;
    last_intent?: string;
  };
}
```

### 4.4 Layer 2 Output (Final Response)

```typescript
interface LocalSLMOutput {
  content: string;  // Markdown-formatted Persian response
  format: "table" | "bullets" | "prose" | "mixed";
  sources?: Array<{
    tool: string;
    collection?: string;
    result_ids: string[];
  }>;
  metadata: {
    model: "qwen2.5-1.5b-instruct";
    tokens_used: number;
    latency_ms: number;
    grounded: boolean;  // True if all claims traceable to tool_results
  };
}
```

---

## 5. MESSAGE PASSING PROTOCOL (Layer-to-Layer)

### 5.1 Full Request Flow (Laravel Orchestrator)

```mermaid
sequenceDiagram
    participant U as User
    participant L as Laravel API
    participant C as Cloud LLM (Layer 1)
    participant T as Tool Engine
    participant S as Local SLM (Layer 2)
    
    U->>L: POST /api/v1/chat/completions {messages, context}
    L->>L: Auth, Rate Limit, Cost Guard, RBAC
    L->>C: POST /chat/completions {messages, tools, context}
    C-->>L: {intent, tool_calls[], synthesis_hints}
    L->>T: Execute tool_calls[] sequentially
    T-->>L: ToolResult[] (typed, validated)
    L->>S: POST /synthesize {user_query, intent, tool_results, synthesis_hints}
    S-->>L: {content, format, sources, metadata}
    L->>L: Persist conversation (ChatConversation, ChatMessage)
    L-->>U: SSE stream: assistant_message {content, sources}
```

### 5.2 HTTP Contracts

#### Cloud LLM Endpoint (mimo-adapter)
```
POST http://mimo-adapter:8000/v1/chat/completions
Headers: Authorization: Bearer <key>, Content-Type: application/json
Body: {
  "model": "youse",
  "messages": [...],
  "tools": [...],  // OpenAI function definitions
  "tool_choice": "auto",
  "temperature": 0.1,
  "max_tokens": 512,
  "stream": false
}
Response: { "choices": [{ "message": { "tool_calls": [...] } }] }
```

#### Local Tool Engine (Python AI Service)
```
POST http://sima-ai-service:8001/tools/execute
Headers: X-HMAC-Signature, Content-Type: application/json
Body: { "tool_calls": ToolCallRequest[], "context": { "user_id", "allowed_collections" } }
Response: { "results": ToolResult[] }
```

#### Local SLM Endpoint (Ollama)
```
POST http://ollama:11434/api/chat
Headers: Content-Type: application/json
Body: {
  "model": "qwen2.5:1.5b-instruct",
  "messages": [
    {"role": "system", "content": "<LAYER_2_SYSTEM_PROMPT>"},
    {"role": "user", "content": "<JSON.stringify(LocalSLMInput)>"}
  ],
  "options": {
    "temperature": 0.1,
    "top_p": 0.9,
    "top_k": 20,
    "num_predict": 1024,
    "repeat_penalty": 1.1,
    "stop": ["</s>", "<|im_end|>", "###"]
  },
  "stream": false
}
Response: { "message": { "content": "..." }, "eval_count": 450, "eval_duration": 1200000000 }
```

### 5.3 Error Handling & Fallbacks

| Failure Point | Fallback Behavior |
|---------------|-------------------|
| Cloud LLM timeout (30s) | Retry once → Fallback to deterministic IntentParser → Local SLM with empty tool_results |
| Cloud LLM invalid JSON | Parse repair → Retry once → Fallback |
| Tool execution error | Return error in ToolResult → Local SLM synthesizes "خطا در بازیابی داده" |
| Local SLM timeout (60s) | Return truncated response → Log warning |
| Local SLM hallucination detected | Post-process guardrail: strip unverified claims → Append "برخی جزئیات قابل تأیید نیستند" |

### 5.4 Observability (Trace Context)

Every request carries `trace_id` (UUID v7) propagated through all layers:

```json
{
  "trace_id": "0192f0c1-23a4-7b8c-9d0e-1f2a3b4c5d6e",
  "span": {
    "cloud_llm": { "latency_ms": 1200, "tokens_in": 800, "tokens_out": 150 },
    "tools": [
      { "tool": "search_collection", "latency_ms": 45, "results": 5 },
      { "tool": "screen_candidate", "latency_ms": 2800, "results": 1 }
    ],
    "local_slm": { "latency_ms": 850, "tokens_in": 1200, "tokens_out": 380 }
  }
}
```

---

## 6. ZERO-LEAK GUARDRAIL CONFIGURATION (Admin UI)

### 6.1 Data Classification Matrix

| Data Category | Source Tables/Collections | Cloud LLM Access | Local SLM Access | Configurable |
|---------------|--------------------------|------------------|------------------|--------------|
| Candidate PII (name, email, phone, national_code) | `candidates` | ❌ NEVER | ✅ Sanitized (name only) | ✅ |
| Candidate Salary | `candidates.expected_salary` | ❌ NEVER | ❌ NEVER | ✅ |
| Candidate Raw Profile | `candidates.raw_profile` | ❌ NEVER | ✅ Skills/Exp only | ✅ |
| Employee PII | `users` (HR) | ❌ NEVER | ❌ NEVER | ✅ |
| Org Structure | `departments` | ❌ NEVER | ✅ Aggregated counts | ✅ |
| Engineering Standards | `engineering-standards` collection | ❌ NEVER | ✅ Searchable | ✅ |
| HR Policies | `hr-policies` collection | ❌ NEVER | ✅ Searchable | ✅ |
| Job Posts (public) | `jobvision-chat` | ✅ Via search_collection | ✅ Full | ✅ |
| Job Posts (internal/ACL) | `jobvision-chat` (acl_roles) | ❌ If restricted | ✅ If authorized | ✅ |

### 6.2 Numeric Pattern Guardrails (Configurable)

```yaml
# Admin UI stores as JSON in guardrail_settings table
pii_numeric_patterns:
  national_code_iran:
    pattern: "\\b\\d{10}\\b"
    action: "block"  # block | mask | allow
    description: "Iranian National Code (10 digits)"
  mobile_iran:
    pattern: "(\\+?98|0)?9\\d{9}"
    action: "block"
    description: "Iranian Mobile Number"
  salary_amount:
    pattern: "\\d+\\s*(تومان|ریال|USD|EUR|دالر|یورو)"
    action: "block"
    description: "Salary with currency"
  whitelist:
    ports: ["80", "443", "8000", "5173", "5432", "6379"]
    metrics: "/\\d+\\s*(psi|bar|kpa|mpa|°c|°f|percent|%|kg|g|mb|gb|tb)/i"
```

### 6.3 Enforcement Points

1. **Pre-Cloud LLM** (Laravel): Strip/redact PII from messages before sending to mimo-adapter
2. **Tool Definitions** (ToolRegistry): Schemas exclude PII fields (no email, phone in search_collection args)
3. **Tool Results** (Tool Engine): Sanitize results before passing to Local SLM
4. **Post-Local SLM** (Laravel): Final PII scan on generated response before SSE to user

---

## 7. DEPLOYMENT CONFIGURATION

### 7.1 Environment Variables

```bash
# Cloud LLM (mimo-adapter)
LLM_BASE_URL=http://mimo-adapter:8000
LLM_API_KEY=${MIMO_ADAPTER_KEY}
LLM_DEFAULT_MODEL=youse
LLM_TIMEOUT=30
LLM_MAX_RETRIES=2

# Local SLM (Ollama)
OLLAMA_BASE_URL=http://ollama:11434
OLLAMA_MODEL=qwen2.5:1.5b-instruct
OLLAMA_TIMEOUT=60
OLLAMA_NUM_CTX=4096
OLLAMA_NUM_THREAD=3
OLLAMA_NUM_GPU=0  # CPU-only on 4GB RAM

# Tool Engine (Python AI Service)
AI_SERVICE_URL=http://sima-ai-service:8001
AI_SERVICE_HMAC_SECRET=${AI_SERVICE_HMAC_SECRET}

# Guardrails
CHAT_GUARDRAILS_PIL_ENABLED=true
CHAT_GUARDRAILS_INJECTION_ENABLED=true
CHAT_GUARDRAILS_TOXICITY_ENABLED=true
```

### 7.2 Resource Limits (Docker Compose)

```yaml
services:
  sima-ai-service:
    mem_limit: 2g
    cpus: '2.0'
    deploy:
      resources:
        limits:
          memory: 2G
          cpus: '2.0'
        reservations:
          memory: 512M
          cpus: '0.5'
  
  ollama:
    mem_limit: 4g
    cpus: '3.0'
    deploy:
      resources:
        limits:
          memory: 4G
          cpus: '3.0'
```

---

## 8. TESTING & VALIDATION

### 8.1 Layer 1 (Cloud LLM) Tests

```python
# Test cases for planner/router
test_cases = [
    # Intent classification accuracy
    ("کارجوی پایتون با ۳ سال تجربه", "candidate_search"),
    ("چند آگهی فعال داریم؟", "job_count"),
    ("سلام، چطوری؟", "chat"),
    
    # Tool call correctness
    # - search_collection with correct collection
    # - screen_candidate only after search_collection returns UUIDs
    # - web_search only for public knowledge queries
    
    # Zero-leak verification
    # - No PII in tool arguments
    # - No internal doc references in web_search
]
```

### 8.2 Layer 2 (Local SLM) Tests

```python
# Groundedness tests
def test_no_hallucination():
    input = LocalSLMInput(
        tool_results=[SearchCollectionResult(matches=[...])],
        synthesis_hints={"response_format": "mixed"}
    )
    output = local_slm.synthesize(input)
    
    # Every factual claim must trace to tool_results
    claims = extract_claims(output.content)
    for claim in claims:
        assert is_grounded(claim, input.tool_results), f"Ungrounded: {claim}"

# Format adherence
def test_format_adherence():
    for fmt in ["table", "bullets", "prose", "mixed"]:
        input = LocalSLMInput(synthesis_hints={"response_format": fmt})
        output = local_slm.synthesize(input)
        assert detect_format(output.content) == fmt
```

### 8.3 End-to-End Integration Tests

```bash
# Run in CI pipeline
make test tests/Integration/DualLLMArchitectureTest.php

# Scenarios:
# 1. Candidate search → screen_candidate → mixed response
# 2. Job count → prose + stats
# 3. General chat → prose only
# 4. Web search query → public knowledge synthesis
# 5. PII injection attempt → blocked at guardrail
# 6. Tool failure → graceful degradation
```

---

## 9. MIGRATION CHECKLIST (From Current Monolithic)

| Component | Current (Laravel) | Target (Hybrid) | Status |
|-----------|-------------------|-----------------|--------|
| Intent Classification | LLMClassifier (PHP) | Cloud LLM Planner | 🔄 Planned |
| Prompt Building | PromptBuilder (PHP) | Cloud LLM (planner) + Local SLM (synthesizer) | 🔄 Planned |
| RAG Retrieval | DatabaseRetrieval | search_collection tool | 🔄 Planned |
| Tool Execution | ToolRegistry (PHP) | Python AI Service Tool Engine | 🔄 Planned |
| Response Generation | mimo-adapter (Cloud) | Local SLM (Qwen 1.5B) | 🔄 Planned |
| Streaming SSE | ChatController | Laravel proxies Python SSE | 🔄 Planned |
| Conversation Persistence | ChatConversation/Message | Unchanged (Laravel) | ✅ Keep |
| Auth/RBAC/Rate Limit | Laravel Middleware | Unchanged (Pre-flight) | ✅ Keep |
| Guardrails | GuardrailSettingsManager | Enhanced + Admin UI | 🔄 Planned |

---

## 10. APPENDIX: PROMPT TEMPLATES AS YAML (For Python AI Service)

### prompts/planner_router.yaml
```yaml
name: "planner_router"
version: "1.0"
model: "youse"
temperature: 0.1
max_tokens: 512
response_format: "json_object"
system: |
  {{LAYER_1_SYSTEM_PROMPT}}
  
  CURRENT_DATE: {{current_date}}
  USER_LANGUAGE: {{user_language}}
  AVAILABLE_COLLECTIONS: {{available_collections}}
  AVAILABLE_TOOLS: {{available_tools}}
  CONVERSATION_TURNS: {{conversation_turns}}
  USER_ROLE: {{user_role}}
  ALLOWED_COLLECTIONS: {{allowed_collections}}
```

### prompts/local_synthesizer.yaml
```yaml
name: "local_synthesizer"
version: "1.0"
model: "qwen2.5:1.5b-instruct"
temperature: 0.1
top_p: 0.9
top_k: 20
num_predict: 1024
repeat_penalty: 1.1
stop: ["</s>", "<|im_end|>", "###"]
system: |
  {{LAYER_2_SYSTEM_PROMPT}}
user_template: |
  {{json_encode(local_slm_input)}}
```

---

**Document Version:** 1.0  
**Next Review:** After Phase 1 implementation  
**Owner:** AI Architecture Team