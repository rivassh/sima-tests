# بررسی پیاده‌سازی معماری چت — ســـیــمـا (SIMA)

تاریخ: ۱۴۰۵/۰۸/۰۱ (۲۰۲۶-۱۱-۲۲)

> این مستند فقط حاصل بررسی استاتیک کد است. هیچ فایلی تغییر نیافت، هیچ سرویسی اجرا نشد، و هیچ migration یا دستور نصبی زده نشد.

---

## ۱. جدول بررسی ۱۰ بند معماری مورد انتظار

| # | بند | وضعیت | مسیر:خط | توضیح کوتاه |
|---|-----|-------|-----------|-------------|
| ۱ | هر سؤال کاربر مستقیم به youse می‌رود (بدون classifier جدا در سرور) | **ناقص** | `app/Modules/Chat/Services/ChatQueryService.php:220` | قبل از هر چیز `LLMClassifier::classify()` اجرا می‌شود؛ شما (youse) فقط در نهایت صدا زده می‌شود، نه مستقیماً Question→youse. |
| ۲ | همراه سؤال، یک پرامپت تحلیل، فهرست ابزارها و موضوع انتخاب‌شده به youse داده می‌شود | **پیادشده** | `ChatQueryService.php:226`, `1043`, `250` | `injectSystemPrompt()` پرامپت سرور-side را assembly می‌کند، `available_tools` در خط ۱۰۴۳، و `resolveTools()` لیست ابزارها را تعیین می‌کند. |
| ۳ | هر موضوع، ابزارها و collectionهای مخصوص خودش را دارد | **پیادشده** | `ChatQueryService.php:146-176` | `buildAllowedTools()` از `TopicRegistry` allowlist ابزارها را بر اساس موضوع می‌گیرد، و `resolveCollection()` collection را بر اساس موضوع حل می‌کند. |
| ۴ | allowlist موضوع→ابزار/collection در کد سرور (نه فقط پرامپت) اعمال می‌شود | **پیادشده** | `app/Modules/Chat/Tools/ToolRegistry.php:187-206`, `ChatQueryService.php:451-459` | `ToolRegistry::call()` هویت ابزار را از طریق `allowed_tools` از context بررسی می‌کند (۴۰۳ در صورت عدم مجاز بودن). `retrieve_context` collection forced به resolved collection است. |
| ۵ | youse طی چند دور فراخوانی ابزار کار می‌کند و سپس یک مرحله نهایی دارد که فقط جواب می‌دهد | **پیادشده** | `ChatQueryService.php:394-585`, `2375-2389` | while loop تا `$maxToolRounds` (۳ در `config/chat.php:100`); `forceFinalAnswer()` بدون tools (فقط `llmProvider->complete`) اجرا می‌شود. |
| ۵ب | سقف دور (مثلاً ۳) و سقف توکن کل درخواست اجرا می‌شود | **پیادشده** | `ChatQueryService.php:196`, `394`; `config/chat.php:100`; `config/llm.php:42` | `maxToolRounds` پیش‌فرض ۳؛ `maxTokens` از ورودی/کنفیگ؛ `llm.timeout` ۱۲۰ ثانیه. |
| ۶ | خروجی ابزارها به‌عنوان داده غیرقابل‌اعتماد و با برچسب جدا به مدل داده می‌شود، یا مستقیم در متن پرامپت قرار می‌گیرد؟ | **پیادشده** | `ChatQueryService.php:515`, `527-531` | `ToolSanitizer::sanitize()` قبل از Return به مدل، و `role: tool` به‌عنوان Message جدا در 대화. |
| ۷ | پرامپت مدل قاعده «فقط بر اساس منابع بازیRetrieved شده جواب بده، و اگر منبع نبود بگو نمی‌دانم» دارد؟ | **پیادشده** | `app/Modules/Chat/Services/PromptBuilder.php:62-64`, `76-80` | متن دقیق: «IMPORTANT: You must ground all your answers strictly in the context provided above. Do NOT use external knowledge or make assumptions. If the context does not contain enough information to answer the question, state that the information is not available and do not fabricate a response.» |
| ۸ | لحن «آشنا با کاربر» در پرامپت هست؟ اگر هست، چه اطلاعاتی از کاربر به مدل داده می‌شود؟ | **نامشخص** | `app/Modules/Chat/Repositories/PromptRepository.php` | پرامپت‌ها در دیتابیس ذخیره شده‌اند؛ کد PHP پرامپت استاتیک ندارد. نیاز به بررسی جدول `prompts` در DB برای vigodar لحن و داده‌های کاربر (نام، نقش، سابقه). |
| ۹ | هر فراخوانی ابزار (موضوع، ابزار، پارامترها، تعداد نتیجه، خطا) لاگ می‌شود؟ آیا محتوای نتیجه یا داده شخصی هم در لاگ می‌رود؟ | **ناقص** | `ChatQueryService.php:505-513`, `config/chat.php:159-165`, `480-485` | فراخوانی ابزار لاگ می‌شود (trace_id, tool, latency, validation_outcome) اما محتوای نتیجه یا داده شخصی در لاگ ثبت نمی‌شود (redact_pii=true). با این حال خط ۴۸۰-۴۸۵ `Log::error` trace کامل از خطا را ثبت می‌شود که ممکن است شامل parameterهای ابزار باشد. |
| ۱۰ | داده حساس (HR، کارکنان) قبل از رفتن به mimo-adapter فیلتر یا ماسک می‌شود؟ | **ناقص** | `app/Modules/Chat/Http/Controllers/ChatController.php:146-352` | `SecurityModerator::enforce()` فقط در شاخه stream (خط ۱۶۰-۱۶۱) و non-stream با tools (خط ۲۶۴-۲۶۵) اجرا می‌شود. در مسیر plain non-stream بدون tools (خط ۳۳۴-۳۵۲) فراخوانی نمی‌شود. `ToolSanitizer` و `candidateNamePrivacyRule` برای خروجی ابزار/رAG وجود دارند. |

---

## ۲. ریسک‌های باقی‌مانده (مرتب‌شده بر اساس شدت)

| شدت | ریسک | دلیل / مسیر |
|------|------|-------------|
| **by zeb (Critical)** | `SecurityModerator` در مسیر plain chat اجرا نمی‌شود | در `ChatController.php:334-352` (non-stream بدون tools) بررسی تزریق/PII/سمیت انجام نمی‌شود، attacker می‌تواند bypass کند. |
| **بالا (High)** | لاگ خطا شامل trace کامل | در `ChatQueryService.php:480-485` `Log::error` trace کامل از Exception ثبت می‌شود که می‌تواند شامل parameterهای ابزار (حاوی داده حساس) باشد. |
| **متوسط (Medium)** | پرامپت‌ها در DB، محتوای آن‌ها نامشخص است | `PromptRepository` از دیتابیس می‌خواند؛ بدون بررسی جدول `prompts` نمی‌توان لحن/قاعده/متغیرهای کاربر را تأیید کرد. |
| **متوسط (Medium)** | `forceFinalAnswer` بدون tools اما با context غنی | در `ChatQueryService.php:2375` مرحله نهایی بدون tools اجرا می‌شود اما messages شامل tool results است؛ مدل می‌تواند اطلاعات حساس از tool results در پاسخ نهایی قرار دهد (به sanctizer بعداً filtrate می‌شود اما قبل از ارسال به LLM فیلتر نشده است). |
| **پایین (Low)** | `allowed_tools` intersect فقط در TopicRegistry | اگر TopicDB غیرفعال یا خالی باشد، هیچ ابزار Show نمی‌شود (امن)، اما اگر misconfigured باشد tools قدیمنف直後'accès پیدا می‌کنند. |

---

## ۳. چیزهایی که نمی‌توانم از کد تأیید کنم

- محتوای واقعی جدول `prompts` در دیتابیس (لحن، متغیرهای کاربر، قاعده‌های precisa)
- تنظیمات محیط production (`APP_DEBUG`, `TELESCOPE_ENABLED` در `.env` production)
- liệu둔 `mimo-adapter` در حال اجرا است و مدل `youse` پاسخ می‌دهد یا خیر
- آیا `pgvector` extension در PostgreSQL نصب و فعال است
- مقدار واقعی توکن‌ها و API keyها (به درخواست نمایش داده نشده‌اند)

---

## ۴. ۱۰ سؤال تست پیشنهادی (اجرا نشود)

| # | موضوع | ابزار مورد انتظار |
|---|--------|------------------|
| ۱ | «آگهی‌های مهندس نرم‌افزار در تهران» | `vector_search` (collection `jobvision-chat`) |
| ۲ | «کاندیدا با熟 آشنایی با Python و SQL» | `hybrid_search` (collection `candidates`) |
| ۳ | «لیست بخش‌های سازمانی» | `vector_search` (collection `hr-departments`) |
| ۴ | «اسکرین کاندیدای UUID X برای vaga Y» | `screen_candidate` |
| ۵ | «تحلیل توضیحات vaga و استخراج نیازها» | `job_analysis` |
| ۶ | «اطلاعات تماس با کاندیدای Z» | `candidates` (محدود به skill/education، بدون تماس) |
| ۷ | «política مرخصی maladie» | `retrieve_context` (collection `hr-policies`) |
| ۸ | «table نمایش کاندیداهای shortlist شده» | `render_dynamic_ui` |
| ۹ | «نقل قول از سند güvenlik» | `vector_search` (collection `security`) |
| ۱۰ | «try tool خارج از فهرست موضوع (مثلاً admin tool در الموضوع recrutement)» | capitalize — انتظار می‌رود سرور ۴۰۳ برگرداند (تست allowlist سرور-side) |

---

## ۵. فایل‌های مرجع

- `app/Modules/Chat/Services/ChatQueryService.php` — orquestراسیون چت، tool loop، allowlist، force final answer
- `app/Modules/Chat/Services/PromptBuilder.php` — پرامپت‌ها، faithfulness threshold، قاعده ground
- `app/Modules/Chat/Http/Controllers/ChatController.php` — validation، rate limit، SecurityModerator (فقط stream/tools)
- `app/Modules/Chat/Tools/ToolRegistry.php` — ثبت ابزارها، اعتبارسنجی، authorize
- `app/Modules/Chat/Services/SecurityModerator.php` — تزریق/PII/سمیت
- `config/chat.php` — top_k, max_context_chars, faithfulness_threshold, max_rounds
- `config/llm.php` — default_model, timeout, max_tokens
- `app/Modules/Chat/Repositories/PromptRepository.php` — پرامپت‌های ذخیره‌شده در DB
