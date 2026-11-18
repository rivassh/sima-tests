<?php

namespace Tests\Unit;

use App\Modules\Chat\Models\ChatGuardrailSetting;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GuardrailSettingsManagerTest extends TestCase
{
    /**
     * In-memory cache backing the mocked cache repository.
     *
     * @var array<string, mixed>
     */
    protected array $cache = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::shouldReceive('tags')->andReturnSelf();
        Cache::shouldReceive('get')->andReturnUsing(fn (string $key) => $this->cache[$key] ?? null);
        Cache::shouldReceive('put')->andReturnUsing(function (string $key, mixed $value) {
            $this->cache[$key] = $value;

            return true;
        });
        Cache::shouldReceive('flush')->andReturnTrue();
    }

    public function test_get_returns_updated_at_as_iso_string(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'pii_enabled',
            'is_enabled' => true,
        ]);

        $result = (new GuardrailSettingsManager)->get('pii_enabled');

        $this->assertIsString($result['updated_at']);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/',
            $result['updated_at']
        );
    }

    public function test_get_returns_null_updated_at_when_no_row_exists(): void
    {
        $result = (new GuardrailSettingsManager)->get('pii_enabled');

        $this->assertNull($result['updated_at']);
    }

    public function test_is_enabled_uses_global_flag_without_an_intent(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'candidate_names_enabled',
            'is_enabled' => false,
            'rules_json' => ['allowed_intents' => ['candidate_search']],
        ]);

        $manager = new GuardrailSettingsManager;

        $this->assertFalse($manager->isEnabled('candidate_names_enabled'));
    }

    public function test_is_enabled_allows_allowlisted_intents_when_globally_disabled(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'candidate_names_enabled',
            'is_enabled' => false,
            'rules_json' => ['allowed_intents' => ['candidate_search']],
        ]);

        $manager = new GuardrailSettingsManager;

        $this->assertTrue($manager->isEnabled('candidate_names_enabled', 'candidate_search'));
    }

    public function test_is_enabled_falls_back_to_global_flag_for_unlisted_intents(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'candidate_names_enabled',
            'is_enabled' => false,
            'rules_json' => ['allowed_intents' => ['candidate_search']],
        ]);

        $manager = new GuardrailSettingsManager;

        $this->assertFalse($manager->isEnabled('candidate_names_enabled', 'general_chat'));
    }

    public function test_is_enabled_keeps_global_enable_for_unlisted_intents(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'candidate_names_enabled',
            'is_enabled' => true,
            'rules_json' => ['allowed_intents' => ['candidate_search']],
        ]);

        $manager = new GuardrailSettingsManager;

        $this->assertTrue($manager->isEnabled('candidate_names_enabled', 'general_chat'));
    }

    public function test_empty_allowlist_ignores_the_intent(): void
    {
        ChatGuardrailSetting::create([
            'key' => 'candidate_names_enabled',
            'is_enabled' => false,
            'rules_json' => ['allowed_intents' => []],
        ]);

        $manager = new GuardrailSettingsManager;

        $this->assertFalse($manager->isEnabled('candidate_names_enabled', 'candidate_search'));
    }
}
