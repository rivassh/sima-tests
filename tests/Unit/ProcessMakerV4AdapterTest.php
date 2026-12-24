<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Integration\ProcessMakerV4Adapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Unit tests for ProcessMakerV4Adapter (task-wbs-074)
 *
 * Tests cover all public methods by mocking the Illuminate HTTP client.
 * Tests verify correct URL construction, query params, body payloads,
 * response normalization, and error handling (missing token, connection
 * errors, non-successful responses).
 */
class ProcessMakerV4AdapterTest extends TestCase
{
    use RefreshDatabase;
    private ProcessMakerV4Adapter $adapter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adapter = new ProcessMakerV4Adapter(
            'http://pm.example.com',
            'test-token-123',
            15,
            5,
            ['times' => 1, 'sleep' => 0]
        );
    }

    /** @test */
    public function teststart_process_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/process_events/proc-001?event=start' => Http::response([
                'data' => [
                    'id' => 'req-456',
                    'status' => 'ACTIVE',
                    'data' => ['foo' => 'bar'],
                ],
            ], 200),
        ]);

        $result = $this->adapter->startProcess('proc-001', 'start', ['var1' => 'value1', 'var2' => 'value2']);

        $this->assertTrue($result['success']);
        $this->assertSame('req-456', $result['request_id']);
        $this->assertSame('ACTIVE', $result['status']);
        $this->assertSame(['foo' => 'bar'], $result['data']);
        $this->assertArrayHasKey('response', $result);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'http://pm.example.com/api/1.0/process_events/proc-001?event=start'
                && $request->hasHeader('Authorization', 'Bearer test-token-123')
                && $request['var1'] === 'value1'
                && $request['var2'] === 'value2';
        });
    }

    /** @test */
    public function testget_process_status_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response([
                'data' => [
                    'status' => 'COMPLETED',
                    'data' => ['result' => 'ok'],
                ],
            ], 200),
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertTrue($result['success']);
        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame(['result' => 'ok'], $result['data']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'http://pm.example.com/api/1.0/requests/req-456'
                && $request->hasHeader('Authorization', 'Bearer test-token-123');
        });
    }

    /** @test */
    public function testget_active_tasks_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/tasks?process_request_id=req-456&per_page=100' => Http::response([
                'data' => [
                    ['id' => 'task-1', 'name' => 'Task 1'],
                    ['id' => 'task-2', 'name' => 'Task 2'],
                ],
                'meta' => ['total' => 2],
            ], 200),
        ]);

        $result = $this->adapter->getActiveTasks('req-456');

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['tasks']);
        $this->assertSame('task-1', $result['tasks'][0]['id']);
        $this->assertSame(['total' => 2], $result['meta']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/api/1.0/tasks')
                && str_contains($request->url(), 'process_request_id=req-456')
                && str_contains($request->url(), 'per_page=100');
        });
    }

    /** @test */
    public function testget_task_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/tasks/task-789' => Http::response([
                'data' => [
                    'id' => 'task-789',
                    'name' => 'Review Form',
                    'assignee' => 'user-123',
                ],
            ], 200),
        ]);

        $result = $this->adapter->getTask('task-789');

        $this->assertTrue($result['success']);
        $this->assertSame('task-789', $result['task']['id']);
        $this->assertSame('Review Form', $result['task']['name']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'http://pm.example.com/api/1.0/tasks/task-789';
        });
    }

    /** @test */
    public function testupdate_variables_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response([
                'data' => ['updated' => true],
            ], 200),
        ]);

        $result = $this->adapter->updateVariables('req-456', ['field1' => 'new-value', 'field2' => 'another']);

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('response', $result);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'http://pm.example.com/api/1.0/requests/req-456'
                && $request['data']['field1'] === 'new-value'
                && $request['data']['field2'] === 'another';
        });
    }

    /** @test */
    public function testcomplete_task_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/tasks/task-789' => Http::response([
                'data' => [
                    'id' => 'task-789',
                    'status' => 'COMPLETED',
                ],
            ], 200),
        ]);

        $result = $this->adapter->completeTask('task-789', ['comment' => 'Approved', 'signature' => 'sig-123']);

        $this->assertTrue($result['success']);
        $this->assertSame('COMPLETED', $result['task']['status']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'http://pm.example.com/api/1.0/tasks/task-789'
                && $request['status'] === 'COMPLETED'
                && $request['data']['comment'] === 'Approved'
                && $request['data']['signature'] === 'sig-123';
        });
    }

    /** @test */
    public function testget_request_files_builds_correct_request_and_normalizes_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456/files' => Http::response([
                'data' => [
                    ['id' => 'file-1', 'name' => 'doc.pdf', 'size' => 1024],
                    ['id' => 'file-2', 'name' => 'image.png', 'size' => 2048],
                ],
            ], 200),
        ]);

        $result = $this->adapter->getRequestFiles('req-456');

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['files']);
        $this->assertSame('doc.pdf', $result['files'][0]['name']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'http://pm.example.com/api/1.0/requests/req-456/files';
        });
    }

    /** @test */
    public function testsync_state_builds_correct_request_with_filters(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests*' => Http::response([
                'data' => [
                    ['id' => 'req-1', 'status' => 'ACTIVE'],
                    ['id' => 'req-2', 'status' => 'ACTIVE'],
                ],
                'meta' => ['total' => 2],
            ], 200),
        ]);

        $result = $this->adapter->syncState([
            'per_page' => 50,
            'type' => 'in_progress',
            'since' => '2026-01-01',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['count']);
        $this->assertCount(2, $result['requests']);
        $this->assertArrayHasKey('synced_at', $result);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/api/1.0/requests')
                && str_contains($request->url(), 'per_page=50')
                && str_contains($request->url(), 'type=in_progress')
                && str_contains($request->url(), 'filter=');
        });
    }

    /** @test */
    public function testsync_state_without_optional_params_uses_defaults(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests?per_page=100' => Http::response([
                'data' => [],
                'meta' => [],
            ], 200),
        ]);

        $result = $this->adapter->syncState([]);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['count']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'http://pm.example.com/api/1.0/requests?per_page=100';
        });
    }

    /** @test */
    public function testsend_returns_error_when_token_is_not_configured(): void
    {
        $adapter = new ProcessMakerV4Adapter('http://pm.example.com', null);

        $result = $adapter->startProcess('proc-001', 'start', ['test' => 'value']);

        $this->assertFalse($result['success']);
        $this->assertSame('ProcessMaker token is not configured.', $result['error']);
        $this->assertNull($result['status']);
        $this->assertNull($result['response']);
    }

    /** @test */
    public function testsend_returns_error_when_token_is_empty_string(): void
    {
        $adapter = new ProcessMakerV4Adapter('http://pm.example.com', '');

        $result = $adapter->getProcessStatus('req-456');

        $this->assertFalse($result['success']);
        $this->assertSame('ProcessMaker token is not configured.', $result['error']);
    }

    /** @test */
    public function testsend_returns_error_on_connection_exception(): void
    {
        Http::fake([
            '*' => function () {
                throw new ConnectionException('Connection refused');
            },
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Connection to ProcessMaker failed', $result['error']);
        $this->assertNull($result['status']);
    }

    /** @test */
    public function testsend_returns_error_on_non_successful_response(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response([
                'message' => 'Not Found',
            ], 404),
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('failed with status 404', $result['error']);
        $this->assertSame(404, $result['status']);
        $this->assertArrayHasKey('response', $result);
    }

    /** @test */
    public function testsend_returns_error_on_server_error(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response([
                'error' => 'Internal Server Error',
            ], 500),
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertFalse($result['success']);
        $this->assertSame(500, $result['status']);
        $this->assertStringContainsString('Internal Server Error', $result['response']['error']);
    }

    /** @test */
    public function testsend_handles_empty_body_response_gracefully(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response('', 200),
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertTrue($result['success']);
        $this->assertSame('unknown', $result['status']);
        $this->assertSame([], $result['data']);
    }

    /** @test */
    public function testsend_handles_malformed_json_response_gracefully(): void
    {
        Http::fake([
            'http://pm.example.com/api/1.0/requests/req-456' => Http::response('not json', 200),
        ]);

        $result = $this->adapter->getProcessStatus('req-456');

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('response', $result);
    }

    /** @test */
    public function testconstructor_sets_defaults_when_not_provided(): void
    {
        $adapter = new ProcessMakerV4Adapter('http://pm.example.com', 'token');

        $reflection = new \ReflectionClass($adapter);

        $baseUrl = $reflection->getProperty('baseUrl');
        $baseUrl->setAccessible(true);
        $this->assertSame('http://pm.example.com', $baseUrl->getValue($adapter));

        $token = $reflection->getProperty('token');
        $token->setAccessible(true);
        $this->assertSame('token', $token->getValue($adapter));

        $timeout = $reflection->getProperty('timeout');
        $timeout->setAccessible(true);
        $this->assertSame(15, $timeout->getValue($adapter));

        $connectTimeout = $reflection->getProperty('connectTimeout');
        $connectTimeout->setAccessible(true);
        $this->assertSame(5, $connectTimeout->getValue($adapter));

        $retry = $reflection->getProperty('retry');
        $retry->setAccessible(true);
        $this->assertSame(['times' => 3, 'sleep' => 1000], $retry->getValue($adapter));
    }

    /** @test */
    public function testurl_method_strips_null_and_empty_query_values(): void
    {
        $adapter = new ProcessMakerV4Adapter('http://pm.example.com', 'token');

        $reflection = new \ReflectionClass($adapter);
        $method = $reflection->getMethod('url');
        $method->setAccessible(true);

        $result = $method->invoke($adapter, '/test/path', [
            'keep' => 'value',
            'remove_null' => null,
            'remove_empty' => '',
            'zero' => '0',
        ]);

        $this->assertSame('/test/path?keep=value&zero=0', $result);
    }
}