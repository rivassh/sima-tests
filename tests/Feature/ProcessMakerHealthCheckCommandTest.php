<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * processmaker:health-check command.
 *
 * Regression guard for the stage incident where ProcessMaker was not
 * running at all while Http::fake adapter tests were green: this command
 * performs a real (faked-transport) probe and strict config completeness,
 * and must fail loudly when the server is unreachable or config is absent.
 */
class ProcessMakerHealthCheckCommandTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'processmaker.base_url' => 'http://pm.example.com',
            'processmaker.token' => 'test-token',
            'processmaker.enabled' => true,
            'processmaker.process_ids' => [
                'req1' => ['process_id' => '10', 'start_event_node_id' => 'node-1'],
                'req2' => ['process_id' => '20', 'start_event_node_id' => 'node-2'],
            ],
        ]);
    }

    public function test_healthy_probe_passes_strict(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests*' => Http::response(['data' => []], 200),
        ]);

        $this->artisan('processmaker:health-check', ['--strict' => true])
            ->expectsOutputToContain('reachable')
            ->assertExitCode(0);
    }

    public function test_missing_base_url_fails(): void
    {
        config(['processmaker.base_url' => '']);

        $this->artisan('processmaker:health-check')
            ->assertExitCode(1);
    }

    public function test_unreachable_server_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->artisan('processmaker:health-check')
            ->assertExitCode(1);
    }

    public function test_auth_rejection_fails(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests*' => Http::response(['message' => 'Unauthenticated'], 401),
        ]);

        $this->artisan('processmaker:health-check')
            ->assertExitCode(1);
    }

    public function test_strict_fails_when_disabled_despite_reachable_server(): void
    {
        config(['processmaker.enabled' => false]);

        Http::fake([
            'http://pm.example.com/api/1.0/requests*' => Http::response(['data' => []], 200),
        ]);

        // Non-strict: reachable server is enough.
        $this->artisan('processmaker:health-check')->assertExitCode(0);

        // Strict: enabled=false (and any other gap) must fail the gate.
        $this->artisan('processmaker:health-check', ['--strict' => true])
            ->assertExitCode(1);
    }
}
