<?php

namespace App\Services\Chat;

use App\Models\Topic;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use App\Modules\Chat\Services\TopicRegistry;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Log;

/**
 * TopicPluginManager
 *
 * Handles installation of chat topics from three sources:
 * 1. Composer packages (extra.chat-topics)
 * 2. JSON upload
 * 3. Admin UI (direct DB writes)
 */
class TopicPluginManager
{
    /**
     * Discover topics from installed Composer packages.
     *
     * Looks for packages that declare an `extra.chat-topics` array in their
     * composer.json. Each entry must be a topic config array.
     *
     * @return array<string, array>
     */
    public function discoverFromComposer(): array
    {
        $topics = [];

        try {
            $installed = InstalledVersions::getAllInstalled();
        } catch (\Throwable $e) {
            Log::warning('TopicPluginManager: composer discovery failed', [
                'error' => $e->getMessage(),
            ]);
            return $topics;
        }

        foreach ($installed as $packageName => $info) {
            $extra = $info['extra']['chat-topics'] ?? null;

            if ($extra && is_array($extra)) {
                foreach ($extra as $topicConfig) {
                    if (! is_array($topicConfig)) {
                        continue;
                    }

                    $topicConfig['source'] = 'composer';
                    $topicConfig['package_name'] = $packageName;
                    $topics[] = $topicConfig;
                }
            }
        }

        return $topics;
    }

    /**
     * Sync discovered composer topics into the database.
     *
     * @return int Number of topics synced
     */
    public function syncFromComposer(): int
    {
        $discovered = $this->discoverFromComposer();
        $count = 0;

        foreach ($discovered as $config) {
            try {
                $validated = $this->validateTopicConfig($config);

                Topic::updateOrCreate(
                    ['slug' => $validated['slug']],
                    array_merge($validated, ['source' => 'composer'])
                );
                $count++;
            } catch (\Throwable $e) {
                Log::warning('TopicPluginManager: composer sync failed for topic', [
                    'slug' => $config['slug'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        app(TopicRegistry::class)->invalidateCache();

        return $count;
    }

    /**
     * Install topics from a JSON file.
     *
     * The JSON must be an array of topic config objects.
     *
     * @param  string  $jsonPath  Path to the JSON file
     * @return array{created: int, updated: int, errors: array}
     */
    public function installFromJson(string $jsonPath): array
    {
        if (! file_exists($jsonPath)) {
            throw new \InvalidArgumentException("JSON file not found: {$jsonPath}");
        }

        $data = json_decode(file_get_contents($jsonPath), true);

        if (! is_array($data)) {
            throw new \InvalidArgumentException('JSON must be an array of topics');
        }

        $results = ['created' => 0, 'updated' => 0, 'errors' => []];

        foreach ($data as $topicConfig) {
            if (! is_array($topicConfig)) {
                $results['errors'][] = [
                    'slug' => 'unknown',
                    'error' => 'Topic config must be an array',
                ];
                continue;
            }

            try {
                $validated = $this->validateTopicConfig($topicConfig);

                $topic = Topic::updateOrCreate(
                    ['slug' => $validated['slug']],
                    array_merge($validated, ['source' => 'json_upload'])
                );

                if ($topic->wasRecentlyCreated) {
                    $results['created']++;
                } else {
                    $results['updated']++;
                }
            } catch (\Throwable $e) {
                $results['errors'][] = [
                    'slug' => $topicConfig['slug'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ];
            }
        }

        app(TopicRegistry::class)->invalidateCache();

        return $results;
    }

    /**
     * Validate a topic config array.
     *
     * @param  array  $config
     * @return array
     *
     * @throws \InvalidArgumentException
     */
    public function validateTopicConfig(array $config): array
    {
        $required = ['slug', 'label'];
        foreach ($required as $field) {
            if (empty($config[$field])) {
                throw new \InvalidArgumentException("Missing required field: {$field}");
            }
        }

        // Validate slug format
        if (! preg_match('/^[a-z0-9-]+$/', $config['slug'])) {
            throw new \InvalidArgumentException('Slug must be lowercase alphanumeric with hyphens');
        }

        // Validate JSON columns are arrays if present
        $jsonFields = ['collections', 'allowed_tools', 'examples', 'guardrail_config', 'guardrail_rules', 'chat_actions_config'];
        foreach ($jsonFields as $field) {
            if (isset($config[$field]) && ! is_array($config[$field])) {
                throw new \InvalidArgumentException("Field {$field} must be an array");
            }
        }

        // Validate guardrail_config keys
        if (isset($config['guardrail_config']) && is_array($config['guardrail_config'])) {
            $validGuardrails = array_flip(GuardrailSettingsManager::ADMIN_KEYS);
            foreach (array_keys($config['guardrail_config']) as $key) {
                if (! isset($validGuardrails[$key])) {
                    throw new \InvalidArgumentException("Invalid guardrail key: {$key}");
                }
            }
        }

        return $config;
    }
}