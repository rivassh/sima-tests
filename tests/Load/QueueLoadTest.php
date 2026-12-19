<?php

declare(strict_types=1);

namespace Tests\Load;

use App\Jobs\LearningEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base load test for queue processing.
 *
 * QUEUE_CONNECTION=sync in the test environment, so jobs are executed inline
 * on dispatch. This measures dispatch + handle throughput and asserts the
 * queue health endpoint contract. For true async throughput a database/redis
 * connection plus a running worker is required (see known limits).
 */
final class QueueLoadTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_health_endpoint_returns_contract(): void
    {
        $this->get('/api/queue/health')
            ->assertOk()
            ->assertJsonStructure([
                'status', 'service', 'version', 'api_version',
                'queue' => ['driver', 'pending', 'failed'],
            ]);
    }

    public function test_sync_queue_dispatch_and_handle_throughput(): void
    {
        $count = 500;

        $start = hrtime(true);
        for ($i = 0; $i < $count; $i++) {
            dispatch(new LearningEvent(
                'trace-' . $i,
                'span-' . $i,
                null,
                $i,
                'test-tool',
                'read',
                'youse',
                'mimo',
                null,
                null,
                null,
                null,
                'valid',
                null,
                'completed'
            ));
        }
        $end = hrtime(true);

        $seconds = ($end - $start) / 1_000_000_000;
        $jobsPerSecond = $count / $seconds;

        $this->assertGreaterThan(0, $jobsPerSecond);

        fwrite(STDERR, sprintf(
            "[QUEUE load] jobs=%d elapsed=%.4fs jobs/sec=%.1f ms/job=%.3f\n",
            $count, $seconds, $jobsPerSecond, ($seconds / $count) * 1000
        ));
    }
}
