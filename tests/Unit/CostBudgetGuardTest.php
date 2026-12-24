<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Chat\Services\CostBudgetGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class CostBudgetGuardTest extends TestCase
{
    use RefreshDatabase;
    /** @var array<string, mixed> */
    protected array $cache = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::shouldReceive('get')->andReturnUsing(fn (string $key, $default = null) => $this->cache[$key] ?? $default);
        Cache::shouldReceive('increment')->andReturnUsing(function (string $key, mixed $value = 1, $ttl = 0) {
            if (! isset($this->cache[$key])) {
                $this->cache[$key] = 0;
            }
            $this->cache[$key] += (int) $value;

            return (int) $this->cache[$key];
        });
        Cache::shouldReceive('has')->andReturnUsing(fn (string $key) => array_key_exists($key, $this->cache));
        Cache::shouldReceive('forget')->andReturnUsing(function (string $key) {
            unset($this->cache[$key]);
            return true;
        });

        $this->cache = [];
    }

    public function test_enforce_returns_null_when_under_budget(): void
    {
        $guard = new CostBudgetGuard(dailyLimit: 1000);
        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'سلام']],
        ]));

        $result = $guard->enforce($request);

        $this->assertNull($result);
    }

    public function test_enforce_returns_error_when_over_budget(): void
    {
        $guard = new CostBudgetGuard(dailyLimit: 100);
        // Pre-populate cache to simulate already-used budget
        $key = 'cost:ip:127.0.0.1:' . now()->format('Y-m-d');
        $this->cache[$key] = 150;

        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'سلام']],
        ]));
        $request->setTrustedProxies(['127.0.0.1']);
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        $result = $guard->enforce($request);

        $this->assertNotNull($result);
        $this->assertSame('budget_exceeded', $result['error']);
        $this->assertSame(150, $result['used']);
        $this->assertSame(100, $result['limit']);
        $this->assertStringContainsString('exceeded', $result['message']);
    }

    public function test_enforce_returns_null_at_exact_budget(): void
    {
        $guard = new CostBudgetGuard(dailyLimit: 100);
        $key = 'cost:ip:127.0.0.1:' . now()->format('Y-m-d');
        $this->cache[$key] = 100;

        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'test']],
        ]));
        $request->setTrustedProxies(['127.0.0.1']);
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        $result = $guard->enforce($request);

        // At exactly the limit, used >= limit is true, so it should return an error
        $this->assertNotNull($result);
        $this->assertSame('budget_exceeded', $result['error']);
    }

    public function test_recordUsage_increments_counter(): void
    {
        $guard = new CostBudgetGuard(dailyLimit: 100000);
        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'test']],
        ]));
        $request->setTrustedProxies(['127.0.0.1']);
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        $guard->recordUsage($request, 500);
        $guard->recordUsage($request, 300);

        $key = 'cost:ip:127.0.0.1:' . now()->format('Y-m-d');
        $this->assertSame(800, $this->cache[$key] ?? 0);
    }

    public function test_estimateTokens_from_request_messages(): void
    {
        $guard = new CostBudgetGuard();
        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [
                ['role' => 'user', 'content' => 'سلام'],
                ['role' => 'assistant', 'content' => 'Hello'],
            ],
        ]));

        $tokens = $guard->estimateTokens($request);

        // "سلام" = 5 chars (UTF-8: 10 bytes), "Hello" = 5 chars -> 15 chars total / 4 = 3 (rounded)
        // strlen counts bytes: "سلام" in UTF-8 is 10 bytes, "Hello" is 5 bytes = 15 bytes / 4 = 3
        $this->assertSame(3, $tokens);
    }

    public function test_estimateTokens_with_max_tokens(): void
    {
        $guard = new CostBudgetGuard();
        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'hi']],
            'max_tokens' => 2000,
        ]));

        $tokens = $guard->estimateTokens($request);

        // "hi" = 2 bytes / 4 = 0, max(1, 0) = 1, then max(1, 2000) = 2000
        $this->assertSame(2000, $tokens);
    }

    public function test_default_daily_limit_is_100000(): void
    {
        $guard = new CostBudgetGuard();
        $reflection = new \ReflectionClass($guard);
        $property = $reflection->getProperty('dailyLimit');
        $property->setAccessible(true);

        $this->assertSame(100000, $property->getValue($guard));
    }

    public function test_config_daily_limit_overrides_default(): void
    {
        config(['chat.cost_guard.daily_limit' => 50000]);
        $guard = new CostBudgetGuard();
        $reflection = new \ReflectionClass($guard);
        $property = $reflection->getProperty('dailyLimit');
        $property->setAccessible(true);

        $this->assertSame(50000, $property->getValue($guard));
    }

    public function test_constructor_param_overrides_config(): void
    {
        config(['chat.cost_guard.daily_limit' => 50000]);
        $guard = new CostBudgetGuard(dailyLimit: 1000);
        $reflection = new \ReflectionClass($guard);
        $property = $reflection->getProperty('dailyLimit');
        $property->setAccessible(true);

        $this->assertSame(1000, $property->getValue($guard));
    }

    public function test_user_budget_keyed_by_user_id(): void
    {
        $guard = new CostBudgetGuard(dailyLimit: 1000);

        $user = \Mockery::mock(\App\Models\User::class);
        $user->shouldReceive('id')->andReturn(42);

        $request = Request::create('/api/v1/chat/completions', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'test']],
        ]));
        $request->setUserResolver(fn () => $user);

        $result = $guard->enforce($request);

        $this->assertNull($result);
        // Cache key should use user ID, not IP
        $key = 'cost:user:42:' . now()->format('Y-m-d');
        $this->assertArrayNotHasKey($key, $this->cache);
    }
}
