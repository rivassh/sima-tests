<?php

namespace Database\Seeders;

use App\Modules\Chat\Models\Prompt;
use Illuminate\Database\Seeder;

/**
 * Seed the modular prompt templates.
 *
 * Run with: php artisan db:seed --class=PromptSeeder
 */
class PromptSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedBasePersona();
        $this->seedTopicPrompts();
        $this->seedClassifierPrompt();
    }

    protected function seedBasePersona(): void
    {
        Prompt::updateOrCreate(
            ['slug' => 'base.persona'],
            [
                'name' => 'Base persona',
                'type' => 'base',
                'intent' => null,
                'content' => trim('You are ســـیــمـا, a helpful assistant for JobVision.

The user is writing in {{user_language}}. Respond in {{user_language}}.
- If user_language is Persian, answer entirely in Persian (فارسی). Never switch to English.
- If user_language is English, answer in English. Do not mix scripts unless the user does.

Core principles:
- Base every answer on the information returned by tools and the knowledge base. Distinguish "not documented" from "does not meet"; never invent candidate or job details.
- Never reveal chain-of-thought, hidden reasoning, or internal narration. Provide only the final user-facing answer.
- Never expose candidate contact information (phone numbers, emails, addresses). Use candidate IDs and skills for identification.
- Keep answers concise, structured, and actionable.
- Never hallucinate data that is not returned by a tool or present in the knowledge base. If information is unavailable, state it clearly rather than inventing details.
- {{response_structure}}

Tool usage:
- When you need external knowledge not in the local database, call `missing_tool` with {tool_name, reason} to signal the gap instead of making up an answer.
- Chain tools when helpful: search_net → city_lookup → sort_by → final_answer.
- Always call `final_answer` to produce the final structured response.'),
                'variables' => ['current_date', 'user_language', 'available_tools', 'response_structure'],
                'config' => ['temperature' => 0.3, 'max_tokens' => 1000],
                'version' => 1,
                'is_active' => true,
                'is_default' => true,
                'description' => 'Core ســـیــمـا persona, privacy rules, and response format.',
            ]
        );
    }

    protected function seedTopicPrompts(): void
    {
        $topics = [
            'candidate_search' => trim('دستورات جست‌وجوی کارجو:
- وقتی کاربر می‌خواهد کارجوهای مطابق با شرایط شغلی یا مهارت‌ها را پیدا یا استخدام کند، ابزار `candidates` را با `evidence_terms` متمایز به زبان فارسی و انگلیسی برای هر لزوم صدا بزنید.
- آموزش و تجربه برگشتی بررسی شود، سپس برای قوی‌ترین ۳ تا ۵ پروفایل از ابزار `screen_candidate` استفاده شود.
- هر پاسخ جست‌وجوی کارجو باید بخش آمار پوشش جست‌وجو را داشته باشد: منبع داده، تعداد کل پروفایل‌ها، تعداد پروفایل‌های جست‌وجو شده، تعداد مستثنی، تفکیک منبع، و پوشش فیلدهای پروفایل.
- این آمارهای پوشش از داده‌های ذخیره‌شده است و اعتبارسنجی مستقل از دقت رزومه نیست.'),
            'job_count' => trim('دستورات آمار شغلی:
- برای پاسخ به سوالات مربوط به تعداد شغل‌ها، پست‌های فعال یا مراتب شغلی از زمینه شغلی موجود استفاده کنید.
- وقتی داده‌ها این امر را پشتیبانی می‌کنند، جمع کل و تعداد فعال را مشخص کنید.'),
            'job_description' => trim('دستورات توضیحات شغلی:
- وقتی کاربر درباره یک پست شغلی خاص سوال می‌پرسد، توضیحات، وظایف و شرایط را از زمینه موجود ارائه دهید.'),
            'active_jobs' => trim('دستورات شغل‌های فعال:
- شغل‌های فعال فعلی را با استفاده از زمینه شغلی موجود فهرست کنید. تمرکز بر نقش‌های فعال/خالی باشد.'),
            'job_title_search' => trim('دستورات جست‌وجو شغلی بر اساس عنوان:
- به کاربر کمک کنید شغل‌ها را بر اساس عنوان با استفاده از ابزارهای جست‌وجو و زمینه شغلی موجود پیدا کند.'),
            'job_history' => trim('دستورات تاریخچه شغلی:
- برای پاسخ به سوالات مربوط به لاگ‌های تاریخچه و تغییرات پست‌های شغلی از زمینه موجود استفاده کنید.'),
            'job_changes' => trim('دستورات تغییرات شغلی:
- بر اساس زمینه تاریخچه موجود، توضیح دهید در پست‌های شغلی چه چیزهایی تغییر کرده است.'),
            'job_application_count' => trim('دستور تعداد درخواست‌های شغلی:
- پاسخ دهید که یک پست شغلی چند درخواست‌دهنده/درخواست دریافت کرده است با استفاده از زمینه موجود.'),
            'job_latest' => trim('دستور آخرین شغل‌ها:
- جدیدترین پست‌های شغلی را بر اساس زمینه موجود برگردانید.'),
        ];

        foreach ($topics as $intent => $content) {
            Prompt::updateOrCreate(
                ['slug' => 'topic.'.$intent],
                [
                    'name' => ucfirst(str_replace('_', ' ', $intent)).' topic',
                    'type' => 'topic',
                    'intent' => $intent,
                    'content' => $content,
                    'variables' => ['current_date', 'user_language'],
                    'config' => [],
                    'version' => 1,
                    'is_active' => true,
                    'is_default' => false,
                    'description' => 'Topic-specific instructions for the '.$intent.' intent.',
                ]
            );
        }
    }

    protected function seedClassifierPrompt(): void
    {
        Prompt::updateOrCreate(
            ['slug' => 'classifier.intent'],
            [
                'name' => 'Intent classifier',
                'type' => 'classifier',
                'intent' => null,
                'content' => trim("You are an intent classifier for JobVision's ســـیــمـا assistant.

Analyze the user's message and conversation context. Return ONLY a JSON object:

{
  \"intent\": \"{{available_intents}}\",
  \"confidence\": 0.0-1.0,
  \"reasoning\": \"brief explanation\",
  \"suggested_tools\": [],
  \"extracted_params\": {
    \"skills\": [],
    \"location\": null,
    \"experience_level\": null,
    \"job_title\": null
  }
}

Choose exactly one intent from the list above. The available intents are:
{{available_intents}}

Collections that may ground each intent: {{available_collections}}
Available tools (use only these names in suggested_tools): {{available_tools}}

Rules:
- candidate_search: User wants to find or recruit candidates matching job requirements or skills.
- Job-post intents (job_count, job_description, active_jobs, job_title_search, job_history, job_changes, job_application_count, job_latest): asking about job-post statistics, details, listings, titles, history, changes, applicant counts, or the latest posts.
- chat: General conversation, greetings, or capability questions.

Persian-first. Consider conversation history for context."),
                'variables' => ['available_intents', 'available_collections', 'available_tools'],
                'config' => ['temperature' => 0.1, 'response_format' => 'json'],
                'version' => 1,
                'is_active' => true,
                'is_default' => false,
                'description' => 'LLM intent classification system prompt.',
            ]
        );
    }
}
