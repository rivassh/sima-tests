<?php

namespace App\Modules\Chat\Console\Commands;

use App\Modules\Chat\Services\ChatQueryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Runs the two initial chat evaluations against sima.
 *
 * Evaluation 1 (1st.prmpt.hlp): plain chat-completions payload — the assistant
 * must answer in Persian about active job areas.
 *
 * Evaluation 2 (2nd.prmpt.hlp): RAG payload with collection_id + top_k — the
 * answer must be grounded in the retrieved job-post knowledge base.
 *
 * Usage:
 *   php artisan chat:evaluate
 *   php artisan chat:evaluate --base-url=http://localhost:8015
 */
class ChatEvaluationCommand extends Command
{
    protected $signature = 'chat:evaluate
                            {--base-url= : Evaluate over HTTP against this base URL instead of running in-process}
                            {--fixture= : Path to a single fixture file (defaults to both initial evaluations)}';

    protected $description = 'Run the two initial chat evaluations (1st.prmpt.hlp, 2nd.prmpt.hlp)';

    public function handle(ChatQueryService $chatService): int
    {
        $baseUrl = $this->option('base-url');
        $fixture = $this->option('fixture');

        $evaluations = $fixture
            ? [['name' => basename($fixture, '.hlp'), 'path' => $fixture]]
            : [
                ['name' => '1st', 'path' => $this->fixturePath('1st.prmpt.hlp')],
                ['name' => '2nd', 'path' => $this->fixturePath('2nd.prmpt.hlp')],
            ];

        $results = [];

        foreach ($evaluations as $evaluation) {
            if (! file_exists($evaluation['path'])) {
                $this->error("Fixture not found: {$evaluation['path']}");

                return self::FAILURE;
            }

            $results[$evaluation['name']] = $this->runEvaluation($evaluation['name'], $evaluation['path'], $baseUrl, $chatService);
        }

        $this->newLine();
        $this->line(str_repeat('=', 70));

        $allPassed = true;
        foreach ($results as $name => $result) {
            $allPassed = $allPassed && $result['passed'];
            $this->line(sprintf(
                '%-6s %-28s %s',
                $name,
                $result['description'],
                $result['passed'] ? '<fg=green>PASS</>' : '<fg=red>FAIL</>'
            ));
            foreach ($result['checks'] as $check) {
                $this->line(sprintf('       %s %s', $check['passed'] ? '[ok]' : '[!!]', $check['name']));
            }
        }

        $this->line(str_repeat('=', 70));

        if ($allPassed) {
            $this->line('<fg=green>Overall: ALL TESTS PASSED</>');

            return self::SUCCESS;
        }

        $this->line('<fg=red>Overall: SOME TESTS FAILED</>');

        return self::FAILURE;
    }

    protected function runEvaluation(string $name, string $path, ?string $baseUrl, ChatQueryService $chatService): array
    {
        $payload = json_decode(file_get_contents($path), true);

        if (! is_array($payload)) {
            $this->error("Invalid JSON in fixture: {$path}");

            return ['passed' => false, 'description' => 'invalid fixture', 'checks' => []];
        }

        $this->newLine();
        $this->line("<options=bold>=== Evaluation {$name} ===</>");
        $this->line("Fixture: {$path}");

        $startedAt = microtime(true);
        $response = $baseUrl
            ? $this->requestOverHttp($baseUrl, $payload)
            : $this->requestInProcess($chatService, $payload);
        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);

        $content = $response['content'] ?? '';

        $checks = [
            $this->check('HTTP 200 / success response', $response['ok'], $response['error'] ?? ''),
            $this->check('Answer is not empty', $content !== '', 'empty content'),
            $this->check('Answer is in Persian', $this->containsPersian($content), 'no Persian characters found'),
        ];

        if ($name === '2nd') {
            // The RAG evaluation must ground its answer in the retrieved job posts.
            $checks[] = $this->check(
                'Answer cites knowledge-base job titles',
                $this->mentionsKnowledgeBaseTitles($content),
                'no seeded job title found in the answer'
            );
            $checks[] = $this->check(
                'Answer mentions job-domain terms',
                $this->looksGrounded($content),
                'no job-domain terms found'
            );
        } else {
            $checks[] = $this->check(
                'Answer covers job areas',
                $this->looksGrounded($content),
                'no job-domain terms found'
            );
        }

        $this->line("Duration: {$durationMs}ms");
        $this->line('Answer: '.mb_substr($content, 0, 400));

        return [
            'passed' => ! in_array(false, array_column($checks, 'passed'), true),
            'description' => "{$name} evaluation",
            'checks' => $checks,
        ];
    }

    protected function requestInProcess(ChatQueryService $chatService, array $payload): array
    {
        try {
            $messages = $payload['messages'] ?? [];
            $model = $payload['model'] ?? 'youse';
            $temperature = $payload['temperature'] ?? 0.3;
            $maxTokens = $payload['max_tokens'] ?? null;

            if (! empty($payload['collection_id'])) {
                $json = $chatService->completeWithCollection(
                    messages: $messages,
                    model: $model,
                    collectionName: $payload['collection_id'],
                    topK: (int) ($payload['top_k'] ?? 5),
                    temperature: $temperature,
                    maxTokens: $maxTokens,
                )->getContent();
            } else {
                $json = $chatService->complete(
                    messages: $messages,
                    model: $model,
                    temperature: $temperature,
                    maxTokens: $maxTokens,
                )->getContent();
            }

            $decoded = json_decode($json, true);

            return [
                'ok' => true,
                'content' => $decoded['data']['choices'][0]['message']['content'] ?? '',
                'error' => null,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'content' => '', 'error' => $e->getMessage()];
        }
    }

    protected function requestOverHttp(string $baseUrl, array $payload): array
    {
        $path = ! empty($payload['collection_id']) ? '/api/v1/chat/query' : '/api/v1/chat/completions';

        try {
            $response = Http::timeout(120)->post(rtrim($baseUrl, '/').$path, $payload);

            if ($response->failed()) {
                return ['ok' => false, 'content' => '', 'error' => "HTTP {$response->status()}"];
            }

            $decoded = $response->json();

            return [
                'ok' => true,
                'content' => $decoded['data']['choices'][0]['message']['content'] ?? '',
                'error' => null,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'content' => '', 'error' => $e->getMessage()];
        }
    }

    protected function check(string $name, bool $passed, string $detail = ''): array
    {
        return ['name' => $name.($passed ? '' : " ({$detail})"), 'passed' => $passed];
    }

    protected function containsPersian(string $text): bool
    {
        return (bool) preg_match('/[\x{0600}-\x{06FF}]/u', $text);
    }

    /**
     * Check that the answer cites job titles that actually exist in the knowledge base.
     */
    protected function mentionsKnowledgeBaseTitles(string $text): bool
    {
        $titles = $this->knowledgeBaseTitles();
        $lower = mb_strtolower($text, 'UTF-8');

        foreach ($titles as $title) {
            if (mb_strpos($lower, mb_strtolower($title, 'UTF-8')) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Titles currently seeded into the job_posts knowledge base.
     *
     * @return array<int, string>
     */
    protected function knowledgeBaseTitles(): array
    {
        try {
            return \Illuminate\Support\Facades\DB::table('job_posts')
                ->pluck('title')
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function looksGrounded(string $text): bool
    {
        $terms = [
            'برنامه‌نویس', 'برنامه نویس', 'توسعه', 'مهندس', 'تحلیل', 'منابع انسانی', 'بازاریابی',
            'فروش', 'مالی', 'حسابداری', 'پشتیبانی', 'مدیر', 'طراح', 'دواپس', 'داده',
            'لاراول', 'پایتون', 'دجنگو', 'کانتینر', 'شغل', 'موقعیت', 'استخدام',
            'developer', 'engineer', 'django', 'docker', 'python', 'laravel',
        ];

        $lower = mb_strtolower($text, 'UTF-8');

        foreach ($terms as $term) {
            if (mb_strpos($lower, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function fixturePath(string $filename): string
    {
        $candidates = [
            base_path("evaluations/{$filename}"),
            base_path("legacy/cchat.adlr.ir/{$filename}"),
            dirname(base_path())."/cchat.adlr.ir/{$filename}",
        ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return $candidates[0];
    }
}
