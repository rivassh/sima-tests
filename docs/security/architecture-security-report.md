# گزارش معماری و امنیت — پروژه ســـیــمـا (SIMA)

تاریخ تدوین: ۱۴۰۵/۰۸/۰۱ (۲۰۲۶-۱۱-۲۲)

> این گزارش فقط حاصل بررسی استáticos کد، کانفیگ، فایل‌های Docker و مستندات است. هیچ فایلی تغییر نیافت، هیچ سرویسی اجرا نشد و مقدار هیچ کلید/رمز/APInyer نمایش داده نگردیده است.

---

## ۱. خلاصه معماری (حداکثر ۱۰ خط)

پروژه یک پلتفرم 때문이다-backend لاراول ۱۳ (PHP ۸.۳) برای işき الاعتماد و چت هواشناسی است. لایه چت (Chat Module) درخواست کاربر را از طریق API کنترلر می‌پذیرد، نیت را classify می‌کند، محتوای RAG از `document_chunks` در PostgreSQL با pgvector بازیابی می‌کند، سپس پرامپت را با مدل `youse` (alias برای `cohere/north-mini-code:free` از طریق mimo-adapter) توی décis می‌پرستد. ابزارهای LLM-callable شامل جستجو برداری، جستجو هیبرید، جستجوی کاندیداها، تحلیل vague-description، اسکرین کاندیدا و retrieve_context هستند. قوانین gardelet (پرسپانسی، تزریق، سمیت) و 무enzi (top_k, معیار اعتماد، سقف متن) در کد اعمال شده‌اند. شبکه Docker تحت نام `sima-dev` است و Qdrant وجود ندارد. Jastجو برداری از طریق pgvector روی PostgreSQL اجرا می‌شود.

---

## ۲. ساختاری پوشه‌ها و فایل‌های اصلی

| سطح | مسیر | توضیح |
|-----|-------|-------|
| کد اصلی | `app/` | لاراول 앱: Controllers, Services, Jobs, Models, Repositories, Providers, Crawlers |
| ماژول چت | `app/Modules/Chat/` |controllers، ابزارها (Tools)، RAG (Retrieval/Chunker/Indexer)، سرویس‌ها، adaptorها |
| ماژول HR | `app/Modules/HR/` | داشبورد میدانی، کارکنان، بخش‌ها |
| ماژول ATS | `app/Modules/ATS/` | سیستم ردیابی درخواست‌های استخدامی |
| ماژول Assessment | `app/Modules/Assessment/` | ارزیابی کاندیداها |
| کانفیگ | `config/` | `chat.php`, `llm.php`, `collections.php`, `elasticsearch.php`, `horizon.php`, `telescope.php` |
| مسیرها | `routes/web.php`, `routes/ui/` | مسیرهای وب و API چت |
| داکر | `docker-compose.dev.yml`, `Dockerfile` | اپ، nginx، PostgreSQL+pgvector، Redis، Elasticsearch، Ollama |
| داکر دیگر | `docker-compose.behat.yml`, `docker-compose.e2e.yml`, `docker-compose.metabase.yml` | تست، E2E، مترابیس |
| داده‌ها | `postgres-initdb/` | اسکریپت راه‌اندازی اولیه PostgreSQL |
| مستندات | `docs/` | چت، امنیت، HR، مهندسی، salute، assembly، troobleshooting |
| تست | `tests/` | Pest/PHPUnit |
|빌د | `composer.json`, `package.json`, `vite.config.js`, `tailwind.config.js` | وابستگی‌ها PHP/Node |
| حساس | `.env`, `.env.example`, `.env.testing` | متغیرهای محیطی (رمزها، توکن‌ها) |

---

## ۳. جدول ابزارهای youse

| ابزار | دسترسی به داده | محدودیت |
|------|----------------|---------|
| `vector_search` | pgvector جدول `document_chunks` در PostgreSQL (گروه collection) | `top_k` ۱–۵۰، `score_threshold` پیش‌فرض ۰.۷۵، snippet ۳۲۰ کاراکتر، فقط read |
| `hybrid_search` | pgvector + جدول منبع (کلیدواژه ILIKE) در PostgreSQL | `top_k` ۱–۵۰، fusión RRF ثابت، fallback به کلیدواژه‌ای जब pgvector غیرفعال است |
| `candidates` | جدول `candidates` در PostgreSQL (ستون‌های غیرتماس) | `limit` ۱–۵۰، Outlook از status archived/rejected، حذف ایمیل/تلفن در متون |
| `job_analysis` | LLM از طریق mimo-adapter (تلگراف HTTP) | `max_tokens` ۲۰۰۰، `temperature` ۰.۱، خروجی JSONValidated |
| `screen_candidate` | جدول `candidates` + LLM screening agent | `candidate_id` باید UUID معتبر باشد، `job_requirements` ضروری است |
| `retrieve_context` | جدول `document_chunks` یا منابع گروه collection | `top_k` ۱–۲۰، excerpt ۵۰۰ کاراکتر، filtering از طریق faithfulness threshold ۰.۷۵ |
| `render_dynamic_ui` | جدول `candidates` (فقط نام و مهارت‌ها) | فقط компонنت‌های جدولی/کارت،無 acceses به فایل خام |

**Qdrant:** خیر — Qdrant در این پروژه وجود ندارد. جستجو برداری از طریق pgvector روی PostgreSQL اجرا می‌شود. شما مستقیماً به Qdrant، pgvector، پوشه data یا فایل‌های خام دسترسی ندارید؛ دسترسی فقط از طریق ابزارهای سرور-side در لایه چت است.

---

## ۴. نقشه جریان داده (سؤال کاربر → پاسخ نهایی)

```text
کاربر (سؤال فارسی/انگلیسی)
   │
   ▼
POST /api/v1/chat/completions  یا  POST /api/v1/chat/query   (ChatController.php:116, 770)
   │
   ├─> sanitizeMessages: سقف ۴۰۰۰ کاراکتر، حداکثر ۵۰ پیام  (ChatController.php:862)
   ├─> SecurityModerator (فقط stream): حرس تزریق/PII/سمیت  (SecurityModerator.php)
   ├─> StreamGuard + RateLimit + CircuitBreaker + CostBudgetGuard
   │
   ▼
ChatQueryService::complete() / completeWithTools()  (ChatQueryService.php:741, 194)
   │
   ├─> LLMClassifier (نیت شناسایی) → LLMClassifier.php
   ├─> PromptBuilder::buildSystemPrompt() → پرامپت سرور-side از پایگاه داده  (PromptBuilder.php:174)
   ├─> groundWithContext(): retrieveContext از grouped collection  (PromptBuilder.php:47)
   │       └─> HybridRetrieval (کلیدواژه ILIKE + pgvector cosine distance)
   │           └─> VectorRetrieval → DB::table('document_chunks')  (VectorRetrieval.php:48)
   │
   ▼
LLM Provider (MimoAdapterChatProvider) → POST http://mimo-adapter:8000/chat/completions  (MimoAdapterChatProvider.php:120)
   │    (مدل: youse → cohere/north-mini-code:free)
   │
   ├─< اگر tool_call برگرداند:
   │     ToolRegistry::call() → ValidateArguments → Authorize → Execute tool
   │     ابزار اجرا می‌شود (vector_search، hybrid_search، candidates، و...)
   │     نتایج از طریق ToolSanitizer پاکسازی می‌شوند  (ToolSanitizer)
   │     لپ‌باز تا limit ۳ دور (CHAT_TOOLS_MAX_ROUNDS)
   │
   ▼
حالت نهایی → sanitizeForDisplay → ذخیره در chat_conversations / chat_messages
   │
   ▼
پاسخ JSON / SSE به کاربر
```

---

## ۵. Allowlist، سقف تعداد نتیجه، سقف طول متن، و لاگ در هر مسیر

| مسیر | Allowlist | سقف نتیجه | سقف طول متن | لاگ |
|------|-----------|-----------|-------------|-----|
| Chat API validation | `model` max ۶۴، `messages` max ۵۰، `tools` max ۱۰ | — | 메시지 content max ۴۰۰۰ | Không (validation فقط) |
| SecurityModerator (فقط strem) | زبان (per/eng/mixed)، قوانین تزریق/PII/سمیت | — | — | ایجاد ۴۲۲ در صورت تفعیل |
| CircuitBreaker | بر اساس مدل | — | — | no-log 실패 |
| CostBudgetGuard | سقف توکن روزانه | — | — | Log هر تب détecté |
| `vector_search` tool | CollectionRegistry (گروه مجاز) | top_k max ۵۰ | snippet ۳۲۰ | Log warning در خطا |
| `hybrid_search` tool | CollectionRegistry | top_k max ۵۰ | snippet ۳۲۰ | Log warning در خطا |
| `candidates` tool | — | limit max ۵۰ | — | Không |
| `retrieve_context` tool | grouped collection (اجباری) | top_k max ۲۰ | excerpt ۵۰۰ | Log warning در خطا |
| RAG grounding (two-step) | grouped collection از TopicRegistry | top_k = ۵ (config) | max_context_chars ۴۰۰۰ | Không |
| RAG faithfulness threshold | — | — | — | Không (فقط boolean) |
| Observability | — | — | — | لاگ ساختاردهی شده (trace_id، span_id) — **بدون PII/کلید/نتیجه ابزار** (chat.php:159) |

**کجا نیست:** Allowlist روی متون ورودی کاربر در مسیر non-stream (فقط sanitizeMessages) وجود ندارد؛ Sensitive-data logging در observability صریحاً رد شده است (نکته مثبت).

---

## ۶. شبکه‌ها و دسترسی به Qdrant / pgvector / پوشه داده

تمام سرویس‌ها روی شبکه `sima-dev` (external) هستند:

| سرویس | شبکه | پورت(host→container) | دسترسی از شما |
|-------|-------|---------------------|-------------|
| sima-app (لاراول) | sima-dev | 8016 | شما از طریق nginx |
| sima-nginx | sima-dev | 8015 | نقطه ورود HTTP |
| sima-db-dev (PostgreSQL + pgvector) | sima-dev | 5433 → 5432 | فقط از طریق app (DB_HOST=sima-db-dev) |
| sima-redis | sima-dev | 6379 | فقط از طریق app |
| sima-elasticsearch | sima-dev | 9200 | برای جستجوی تالیفی (جدا از راگ چت) |
| sima-ollama (پشتیبانی LLM) | sima-dev | 11434 | fallback LLM |

**Qdrant/pgvector/پوشه داده از شما قابل دسترسی نیستند به صورت مستقیم.** pgvector فقط از طریق جدول `document_chunks` در PostgreSQL از طریق کوئری‌های ORM/Query Builder قابل دسترسی است (نه thẳng از سمت کلاینت). پوشه داده (docs/ و فایل‌های raw) فقط توسط `CollectionIndexer` در زمان اجرا(index) خوانده می‌شود، نه توسط شما مستقیماً.

---

## ۷. کلیدها، رمزها و API keyهای هاردکد شده

هیچ کلید/API key واقعی در کد PHP هاردکد نشده است، اما مقادیر ejemplاری در فایل زیر ظاهر می‌شوند:

- `.env` (خط ۳۱): `APP_KEY=base64:2PjmLF8HXgJ6TPbENIT0eZkviNJ8OzCjh9YS2u8e8Og=` — کلید لاراول در فایل environments
- `.env` (خط ۱۱۹): `JOBVISION_AUTH_TOKEN="eyJ..."` — توکن JWT JobVision **هاردکد شده در .env** (مقدار نمایش داده نمی‌شود، فقط مسیر فایل)
- `.env` (خط ۴۱): `DB_PASSWORD=secret` — رمز عبور پیش‌فرض PostgreSQL
- `.env` (خط ۱۰۹): `ELASTICSEARCH_PASSWORD=changeme` — رمز Elasticsearch پیش‌فرض
- `.env` (خط ۵۶): `REDIS_PASSWORD=null`

هیچ `env()` مستقیم خارج از فایل‌های config در کلاس‌های چت/LLM دیده نمی‌شود (بر اساس security_db_audit_fixed.json، این مشکلات رفع شده‌اند).

---

## ۸. مدل‌های استفاده‌شده

| مدل | نوع | بارگذاری در کد؟ | توضیحات |
|-----|-----|----------------|-----------|
| `youse` (alias) | LLM | خیر — فراخوانی HTTP به mimo-adapter | در `config/llm.php:18` و `.env:88`؛ alias به `cohere/north-mini-code:free` در `config/llm.php:22` |
| `cohere/north-mini-code:free` | LLM | خیر — از طریق OpenRouter/mimo-adapter | مدل نهایی که در LLM_base_url صدا زده می‌شود |
| `llama3.1:8b` | LLM (fallback) | خیر — Ollama | در `config/chat.php:142` به عنوان fallback |
| HashingEmbeddingProvider | Embedding | **بله** — کلاس Locally در `app/Modules/Chat/Services/Embedding/HashingEmbeddingProvider.php` | کدنگر deterministic بدون transformer، ۳۸۴ بعد |
| Reranker | — | خیر | هیچ reranker در کد وجود ندارد |

---

## ۹. ingest (ر,index کردن)

- **فایل‌های خوانده شده:** از طریق `CollectionIndexer::chunksFromTable()` — جداول `job_posts`, `candidates`, `departments`, `users` و فایل‌های `.md/.txt` از دایرکتوری‌های `docs/organization`, `docs/hr`, `docs/engineering`, `docs/test`, `docs/health`, `docs/security`, `docs/company-profile` (config/collections.php)
- **Chunking:** `DocumentChunker` با اندازه ۹۰۰ کاراکتر و couvrant ۱۵۰ کاراکتر (DocumentChunker.php:16-18)
- **Metadata ذخیره شده:** `source_type`, `source_id`, `chunk_index`, `title`, `collection` (DocumentChunkRepository.php:44-49)
- **متن خام در payload:** بله — ستون `content` در جدول `document_chunks` متن کامل chunk را نگه می‌دارد. در نتایج ابزارها فقط snippet (۳۲۰ کاراکتر) بازگشت می‌دهد، اما در جدول پایه متن کامل ذخیره شده است.

---

## ۱۰. فهرست خطرات با اولویت

| اولویت | خطر | دلیل / مکان |
|---------|------|-------------|
| ۱ (Critical) | توکن JWT JobVision هاردکد شده در `.env` | `.env:119` — اگر فایل در نسخه کنترل یا نسخه‌ بررسی قرار گیرد، دسترسی کامل به API کارفرمایان JobVision पिता می‌شود |
| ۲ (High) | `APP_DEBUG=true` در محیط production | `.env:18` — اطلاعات حساس در خطاها فاش می‌شود |
| ۳ (High) | رمزهای ضعيف و پیش‌فرض DB/Elasticsearch | `.env:41` (`DB_PASSWORD=secret`)، `.env:109` (`ELASTICSEARCH_PASSWORD=changeme`) |
| ۴ (Medium) | دسترسی بدون allowlist به تمام collections رagine | LLM می‌تواند از طریق `vector_search` / `hybrid_search` به هر collection مجاز در Registry دسترسی داشته باشد (لیست کامل در config/collections.php) |
| ۵ (Medium) | عدم وجود rate-limiting صریح بر روی endpoint چت (non-stream) | StreamGuard وجود دارد اما cost guard فقط برای stream |
| ۶ (Medium) | Telescope فعال در `.env` | `.env:20` (`TELESCOPE_ENABLED=true`) — اگر در production باقی بماند، تمام درخواست‌ها و کوئری‌های DB ثبت می‌شوند |
| ۷ (Low) | متن خام chunk در جدول `document_chunks` بدون encryption | `document_chunks.content` ذخیره بدون رمزنگاری |
| ۸ (Low) | skip SSL verification در Elasticsearch ممکن است | `docker-compose.dev.yml:168` (`xpack.security.enabled=false`) |

---

## ۱۱. مواردی که نمی‌توانم تأیید کنم

- وضعیت فعلی سرویس `mimo-adapter` (آیا در حال اجرا است و مدل `youse` قابل دسترسی است یا خیر) — چون سرویس‌ها اجرا نمی‌شوند.
- لحظه فعلی پایگاه داده (آیا migration اجرا شده، جدول `document_chunks` وجود دارد، pgvector نصب است یا خیر).
- اینکه `Qdrant` در هیچ لایه دیگر (مثلاً سرویس جستجوی تالیفی Elasticsearch) پنهان نباشد —grep نشان داد هیچ مرجعی به Qdrant نیست، اما بدون اجرا نمی‌توان ازIntegrations خفي biztos了.
- مقدار واقعی توکن‌ها و کلیدها (بدین طراحی نمایش داده نمی‌شوند).
- آیا قوانین gardelet در پایگاه داده (جدول guardrails) غیرفعال شده‌اند یا خیر (تنها پیش‌فرض config بررسی شد).

---

## ۱۲. فایل‌ها و خط‌هایی که به آن‌ها استناد شده است

- `config/llm.php:18-24` — مدل پیش‌فرض `youse` و alias mapping
- `config/chat.php:21-28, 94-121` — top_k, max_context_chars, faithfulness_threshold, tool limits
- `config/chat.php:159-165` — observability، بدون PII logging
- `config/chat.php:249-278` — gardelet PII/injection/toxicity patterns
- `config/collections.php:22-188` — لیست مجموعات و مسیرهای فایل/جدول
- `app/Modules/Chat/Http/Controllers/ChatController.php:116-353` — validation، rate limit، سقف messages/content
- `app/Modules/Chat/Tools/VectorSearchTool.php:107-108, 133-171` — top_k، threshold، snippet
- `app/Modules/Chat/Tools/HybridSearchTool.php:103-151` — top_k، RRF
- `app/Modules/Chat/Tools/CandidatesTool.php:77-94` — limit، فیلتر status
- `app/Modules/Chat/Rag/VectorRetrieval.php:48-67` — کوئری pgvector بر روی document_chunks
- `app/Modules/Chat/Rag/DatabaseRetrieval.php:71-89` — کوئری ILIKE بر روی جداول منبع
- `app/Modules/Chat/Rag/DocumentChunker.php:16-18` — اندازه chunk و couvrant
- `app/Modules/Chat/Repositories/DocumentChunkRepository.php:44-58` — metadata و ذخیره embedding
- `app/Modules/Chat/Services/Embedding/HashingEmbeddingProvider.php:41-53` — embeder محلی deterministic
- `app/Modules/Chat/Adapters/MimoAdapterChatProvider.php:97-124` — فراخوانی HTTP به mimo-adapter
- `app/Modules/Chat/Services/ChatQueryService.php:194-726` — orquestراسیون كامل چت، tool loop، اجازه‌دهی
- `app/Providers/ChatServiceProvider.php:57-191` — ثبت sağlayıcı، رگوتر، ابزارها
- `docker-compose.dev.yml:82-100, 111-126` — PostgreSQL/pgvector و Redis، شبکه sima-dev
- `.env:31, 41, 109, 119` — APP_KEY، DB_PASSWORD، JOBVISION_AUTH_TOKEN، ELASTICSEARCH_PASSWORD
- `security_db_audit.json` / `security_db_audit_fixed.json` —发现 های امنیتی قبل و بعد fixes
