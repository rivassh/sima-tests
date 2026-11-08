<?php

namespace App\Modules\Chat\Services;

use Illuminate\Http\Request;

/**
 * Layer 7 — Human / static answer fallback.
 *
 * Pre-checks the user query against an in-memory FAQ knowledge base
 * before reaching the LLM. If a match is found, returns the static
 * answer and skips the LLM entirely — saving cost and latency.
 *
 * FAQ entries are simple keyphrase → answer pairs. Match is case-insensitive
 * substring matching on the user's latest message.
 */
class FaqFallback
{
    /**
     * Keyphrase → answer pairs. Keyphrase is matched against the user's
     * latest message (case-insensitive substring).
     */
    protected array $entries = [
        'what is sima' => 'ســـیــمـا is an enterprise talent management platform with AI-powered chatbot, resume ingestion, Elasticsearch search, and RBAC.',
        'what is the chat endpoint' => 'POST /api/v1/chat/completions — OpenAI-compatible chat completions. Set stream=true for SSE streaming.',
        'how do I search candidates' => 'Use the candidates tool or call GET /api/v1/hr/candidates with search, status, source filters and pagination.',
        'what models are supported' => 'youse and cohere/north-mini-code:free. Other models are blocked by the StreamGuard whitelist.',
        'how to reset password' => 'Contact your system administrator. Password reset is handled via the HR module.',
        'how to add a new department' => 'POST /api/v1/hr/departments with name, parent_id, manager_id, and description.',
        'what is the org chart' => 'GET /api/v1/hr/org-chart returns the hierarchical department tree with employee counts.',
        // Candidate name privacy — only block name-specific queries, NOT skill/count queries
        'candidate names' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'name candidates' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'give me candidate names' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'اسم کارجوها را بده' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'اسم کارجو را بده' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'لیست نام کارجوها' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'نام کارجوها را بده' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'نام کارجوها را نشان بده' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'show candidate names' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'names of candidates' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
        'candidate name' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست.',
    ];

    /**
     * Try to match the user's latest message against the FAQ.
     *
     * @return array|null ['answer' => string] if matched, null otherwise.
     */
    public function match(Request $request): ?array
    {
        $message = $this->latestUserMessage($request);

        if ($message === '') {
            return null;
        }

        $lower = strtolower($message);

        foreach ($this->entries as $keyphrase => $answer) {
            if (str_contains($lower, strtolower($keyphrase))) {
                return ['answer' => $answer];
            }
        }

        // Persian name queries — privacy rule (only blocks name requests, not skill searches)
        if (preg_match('/(?:بده|نمایش|لیست|show|Give|give).*(?:اسم|نام).*کارجو/u', $message)) {
            return ['answer' => 'اطلاعاتی درباره نام کارجوها در داده‌های موجود نیست. لطفاً از شناسه‌های کارجو برای جستجو استفاده کنید.'];
        }

        return null;
    }

    /**
     * Add a new FAQ entry at runtime (useful for admin-configurable FAQs).
     */
    public function add(string $keyphrase, string $answer): void
    {
        $this->entries[$keyphrase] = $answer;
    }

    protected function latestUserMessage(Request $request): string
    {
        $messages = $request->input('messages', []);

        if (!is_array($messages)) {
            return '';
        }

        $last = '';
        foreach (array_reverse($messages) as $msg) {
            if (isset($msg['role'], $msg['content']) && $msg['role'] === 'user' && is_string($msg['content'])) {
                $last = $msg['content'];
                break;
            }
        }

        return $last;
    }
}
