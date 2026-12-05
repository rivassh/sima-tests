<?php

namespace App\Modules\Chat\Repositories;

use App\Modules\Chat\Models\Prompt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Repository for database-stored prompt templates.
 *
 * Active prompts are cached (file/Redis depending on the cache driver) with a
 * short TTL so a database outage degrades gracefully instead of breaking chat.
 */
class PromptRepository
{
    protected int $ttl;

    public function __construct(int $ttl = 300)
    {
        $this->ttl = $ttl;
    }

    /**
     * Get the active base persona prompt.
     */
    public function getActiveBasePrompt(): ?Prompt
    {
        return $this->getCached('base', function () {
            return Prompt::active()
                ->ofType('base')
                ->orderByDesc('is_default')
                ->orderByDesc('version')
                ->orderByDesc('updated_at')
                ->first();
        });
    }

    /**
     * Get the active topic prompt for a given intent.
     */
    public function getActiveTopicPrompt(string $intent): ?Prompt
    {
        return $this->getCached('topic.'.$intent, function () use ($intent) {
            return Prompt::active()
                ->ofType('topic')
                ->forIntent($intent)
                ->orderByDesc('version')
                ->orderByDesc('updated_at')
                ->first();
        });
    }

    /**
     * Get the active classifier prompt.
     */
    public function getClassifierPrompt(): ?Prompt
    {
        return $this->getCached('classifier', function () {
            return Prompt::active()
                ->ofType('classifier')
                ->orderByDesc('version')
                ->orderByDesc('updated_at')
                ->first();
        });
    }

    /**
     * Get any active prompt by slug.
     */
    public function getActivePrompt(string $slug): ?Prompt
    {
        return $this->getCached('slug.'.$slug, function () use ($slug) {
            return Prompt::active()->where('slug', $slug)->first();
        });
    }

    /**
     * Activate a prompt version, deactivating siblings with the same
     * (type, intent) so only one active prompt exists per combo.
     */
    public function activate(string $slug): void
    {
        $prompt = Prompt::where('slug', $slug)->first();
        if ($prompt === null) {
            return;
        }

        Prompt::where('type', $prompt->type)
            ->where('intent', $prompt->intent)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $prompt->update(['is_active' => true]);

        $this->forget('base');
        $this->forget('topic.'.$prompt->intent);
        $this->forget('classifier');
        $this->forget('slug.'.$slug);
    }

    /**
     * Render a `{{variable}}` template with the supplied values. Only scalar
     * values are interpolated; anything else is left untouched.
     */
    public function renderTemplate(string $content, array $variables): string
    {
        foreach ($variables as $key => $value) {
            if (! is_string($key) || $key === '' || Str::contains($key, ['{', '}', ' ', "\n"])) {
                continue;
            }
            if (! is_string($value) && ! is_int($value) && ! is_float($value) && ! is_bool($value)) {
                continue;
            }
            $content = str_replace('{{'.$key.'}}', (string) $value, $content);
        }

        return $content;
    }

    protected function getCached(string $key, \Closure $callback): ?Prompt
    {
        $cacheKey = 'chat.prompt.'.$key;

        try {
            return Cache::get($cacheKey, function () use ($callback) {
                $prompt = $callback();
                if ($prompt !== null) {
                    Cache::put($cacheKey, $prompt, now()->addSeconds($this->ttl));
                }

                return $prompt;
            });
        } catch (\Throwable $e) {
            // Cache/downstream failure: hit the database directly.
            return $callback();
        }
    }

    protected function forget(string $key): void
    {
        try {
            Cache::forget('chat.prompt.'.$key);
        } catch (\Throwable $e) {
            //
        }
    }
}
