<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * ProcessMaker V4 configuration (task-wbs-002 + task-wbs-061)
 *
 * Verifies that the ProcessMaker integration env settings are properly
 * configured from the client-provided credentials template:
 *  - .env.example documents every PROCESSMAKER_* key read by
 *    config/processmaker.php (so a fresh clone can be configured).
 *  - .env.testing pins deterministic defaults so the config layer is
 *    testable without a live PM4 instance.
 *  - config('processmaker.*') resolves with safe defaults (disabled,
 *    retry policy present, user_map is an array, process_ids has per-process objects).
 */
class ProcessMakerConfigTest extends TestCase
{
    use RefreshDatabase;
    /** Keys consumed by config/processmaker.php via env(). */
    private const REQUIRED_KEYS = [
        'PROCESSMAKER_BASE_URL',
        'PROCESSMAKER_TOKEN',
        'PROCESSMAKER_TIMEOUT',
        'PROCESSMAKER_CONNECT_TIMEOUT',
        'PROCESSMAKER_RETRY_TIMES',
        'PROCESSMAKER_RETRY_SLEEP',
        'PROCESSMAKER_REQ1_PROCESS_ID',
        'PROCESSMAKER_REQ2_PROCESS_ID',
        'PROCESSMAKER_REQ1_START_EVENT_NODE_ID',
        'PROCESSMAKER_REQ2_START_EVENT_NODE_ID',
        'PROCESSMAKER_FARGOSTAR_CASE_PROCESS_ID',
        'PROCESSMAKER_FARGOSTAR_CASE_START_EVENT_NODE_ID',
        'PROCESSMAKER_FARGOSTAR_LETTER_PROCESS_ID',
        'PROCESSMAKER_FARGOSTAR_LETTER_START_EVENT_NODE_ID',
        'PROCESSMAKER_USER_MAP',
        'PROCESSMAKER_ENABLED',
    ];

    public function test_env_example_defines_all_processmaker_keys(): void
    {
        $path = base_path('.env.example');
        $this->assertFileExists($path, '.env.example must exist to document env keys.');

        $contents = (string) file_get_contents($path);

        foreach (self::REQUIRED_KEYS as $key) {
            $this->assertStringContainsString(
                $key . '=',
                $contents,
                sprintf('.env.example is missing the %s key.', $key)
            );
        }
    }

    public function test_testing_env_pins_deterministic_processmaker_defaults(): void
    {
        $path = base_path('.env.testing');
        $this->assertFileExists($path, '.env.testing must exist for deterministic tests.');

        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('PROCESSMAKER_BASE_URL=', $contents);
        $this->assertStringContainsString('PROCESSMAKER_REQ1_START_EVENT_NODE_ID=', $contents);
        $this->assertStringContainsString('PROCESSMAKER_REQ2_START_EVENT_NODE_ID=', $contents);
        $this->assertStringContainsString('PROCESSMAKER_ENABLED=false', $contents);
    }

    public function test_processmaker_config_resolves_with_safe_defaults(): void
    {
        $this->assertFalse(config('processmaker.enabled'), 'ProcessMaker must be disabled by default.');
        $this->assertArrayHasKey('base_url', config('processmaker'), 'base_url key must exist (no hard-coded host default).');
        $this->assertSame(3, (int) config('processmaker.retry.times'));
        $this->assertIsArray(config('processmaker.user_map'));
        $this->assertIsArray(config('processmaker.process_ids'));
        $this->assertArrayHasKey('req1', config('processmaker.process_ids'));
        $this->assertArrayHasKey('req2', config('processmaker.process_ids'));
    }
}
