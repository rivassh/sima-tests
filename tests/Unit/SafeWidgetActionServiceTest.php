<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\UI\SafeWidgetActionService;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Unit tests for SafeWidgetActionService (task-wbs-045)
 *
 * Tests cover:
 * - Action type whitelist validation
 * - Route whitelist validation
 * - Parameter sanitization (XSS, path traversal, SSRF prevention)
 * - Internal navigation, form submit, open/close widget, internal events
 * - Edge cases: missing fields, invalid formats, forbidden characters
 */
class SafeWidgetActionServiceTest extends TestCase
{
    use RefreshDatabase;
    private SafeWidgetActionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SafeWidgetActionService();
    }

    /** @test */
    public function test_validate_action_rejects_missing_type(): void
    {
        $result = $this->service->validateAction(['params' => []]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('Action type is required', $result['error']);
    }

    /** @test */
    public function test_validate_action_rejects_invalid_type(): void
    {
        $result = $this->service->validateAction(['type' => 'invalid_action', 'params' => []]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('not allowed', $result['error']);
        $this->assertStringContainsString('internal_nav', $result['error']);
    }

    /** @test */
    public function test_validate_action_accepts_all_allowed_types(): void
    {
        $allowedTypes = ['internal_nav', 'open_widget', 'close_widget', 'form_submit', 'internal_event'];

        foreach ($allowedTypes as $type) {
            $action = $this->getMinimalAction($type);
            $result = $this->service->validateAction($action);

            $this->assertTrue($result['valid'], "Type {$type} should be valid: " . ($result['error'] ?? ''));
            $this->assertSame($type, $result['sanitized']['type']);
        }
    }

    /** @test */
    public function test_internal_nav_requires_route(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires field', $result['error']);
    }

    /** @test */
    public function test_internal_nav_rejects_non_whitelisted_route(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'non.existent.route',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('not whitelisted', $result['error']);
    }

    /** @test */
    public function test_internal_nav_accepts_whitelisted_route(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('/dashboard', $result['sanitized']['params']['_route']);
        $this->assertSame('GET', $result['sanitized']['params']['_method']);
    }

    /** @test */
    public function test_internal_nav_resolves_route_parameters(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'hr.candidates.show',
            'params' => ['id' => 'candidate-123'],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertStringContainsString('/hr/candidates/candidate-123', $result['sanitized']['params']['_route']);
    }

    /** @test */
    public function test_internal_nav_rejects_missing_required_route_param(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'hr.candidates.show',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString("requires parameter 'id'", $result['error']);
    }

    /** @test */
    public function test_form_submit_requires_route_and_data(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires field', $result['error']);
    }

    /** @test */
    public function test_form_submit_rejects_non_whitelisted_route(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.evil.endpoint',
            'data' => ['foo' => 'bar'],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('not whitelisted', $result['error']);
    }

    /** @test */
    public function test_form_submit_accepts_whitelisted_api_route(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.chat.completions',
            'data' => ['message' => 'Hello'],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('/api/v1/chat/completions', $result['sanitized']['params']['_route']);
        $this->assertSame('POST', $result['sanitized']['params']['_method']);
    }

    /** @test */
    public function test_form_submit_allows_put_patch_delete_methods(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $result = $this->service->validateAction([
                'type' => 'form_submit',
                'route' => 'api.v1.candidates.update',
                'data' => ['name' => 'Test'],
                'method' => $method,
                'params' => ['id' => 'cand-123'],
            ]);

            $this->assertTrue($result['valid'], "Method {$method} should be allowed");
            $this->assertSame($method, $result['sanitized']['params']['_method']);
        }
    }

    /** @test */
    public function test_form_submit_rejects_invalid_method(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.chat.completions',
            'data' => ['message' => 'Hello'],
            'method' => 'TRACE',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('not allowed', $result['error']);
    }

    /** @test */
    public function test_form_submit_rejects_non_array_data(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.chat.completions',
            'data' => 'not-an-array',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires', $result['error']);
        $this->assertStringContainsString('data', $result['error']);
        $this->assertStringContainsString('array', $result['error']);
    }

    /** @test */
    public function test_open_widget_requires_widget_name(): void
    {
        $result = $this->service->validateAction([
            'type' => 'open_widget',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires field', $result['error']);
    }

    /** @test */
    public function test_open_widget_rejects_invalid_widget_name_format(): void
    {
        $invalidNames = ['123invalid', 'widget-name!', 'widget@name', 'widget name', '-widget', '_private'];

        foreach ($invalidNames as $name) {
            $result = $this->service->validateAction([
                'type' => 'open_widget',
                'widget' => $name,
            ]);

            $this->assertFalse($result['valid'], "Widget name '{$name}' should be rejected");
            $this->assertStringContainsString('Invalid widget name format', $result['error']);
        }
    }

    /** @test */
    public function test_open_widget_accepts_valid_widget_name(): void
    {
        $validNames = ['candidate_card', 'job-table', 'formWidget', 'chart_123', 'widget-name', 'kebab-case'];

        foreach ($validNames as $name) {
            $result = $this->service->validateAction([
                'type' => 'open_widget',
                'widget' => $name,
            ]);

            $this->assertTrue($result['valid'], "Widget name '{$name}' should be accepted: " . ($result['error'] ?? ''));
            $this->assertSame($name, $result['sanitized']['params']['_widget']);
        }
    }

    /** @test */
    public function test_close_widget_requires_widget_id(): void
    {
        $result = $this->service->validateAction([
            'type' => 'close_widget',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires field', $result['error']);
    }

    /** @test */
    public function test_close_widget_accepts_valid_widget_id(): void
    {
        $result = $this->service->validateAction([
            'type' => 'close_widget',
            'widget' => 'widget-abc-123',
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('widget-abc-123', $result['sanitized']['params']['_widget']);
    }

    /** @test */
    public function test_internal_event_requires_event_name(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_event',
            'params' => [],
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('requires field', $result['error']);
    }

    /** @test */
    public function test_internal_event_rejects_unknown_event(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_event',
            'event' => 'evil_event',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('not allowed', $result['error']);
    }

    /** @test */
    public function test_internal_event_accepts_known_events(): void
    {
        $allowedEvents = [
            'refresh', 'filter_change', 'sort_change', 'page_change',
            'selection_change', 'widget_ready', 'widget_error',
            'form_validated', 'modal_open', 'modal_close',
            'sidebar_toggle', 'theme_change', 'language_change',
        ];

        foreach ($allowedEvents as $event) {
            $result = $this->service->validateAction([
                'type' => 'internal_event',
                'event' => $event,
            ]);

            $this->assertTrue($result['valid'], "Event '{$event}' should be accepted: " . ($result['error'] ?? ''));
            $this->assertSame($event, $result['sanitized']['params']['_event']);
        }
    }

    /** @test */
    public function test_sanitize_params_strips_forbidden_characters(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'clean' => 'normal value',
                'with_script' => '<script>alert(1)</script>',
                'with_quotes' => '"quoted" and \'single\'',
                'with_ampersand' => 'a & b',
                'with_null_byte' => "null\0byte",
                'with_newline' => "line1\nline2",
                'with_traversal' => '../../etc/passwd',
                'javascript_url' => 'javascript:alert(1)',
                'explicit_null' => null,
            ],
        ]);

        $this->assertTrue($result['valid']);

        $params = $result['sanitized']['params'];
        $this->assertSame('normal value', $params['clean']);
        // Forbidden strings are stripped entirely (key removed)
        $this->assertArrayNotHasKey('with_script', $params);
        $this->assertArrayNotHasKey('with_quotes', $params);
        $this->assertArrayNotHasKey('with_ampersand', $params);
        // Null byte and newlines are stripped from value but key remains
        $this->assertArrayHasKey('with_null_byte', $params);
        $this->assertSame('nullbyte', $params['with_null_byte']);
        $this->assertArrayHasKey('with_newline', $params);
        $this->assertSame('line1line2', $params['with_newline']);
        // Path traversal and javascript URLs are stripped entirely
        $this->assertArrayNotHasKey('with_traversal', $params);
        $this->assertArrayNotHasKey('javascript_url', $params);
        $this->assertNull($params['explicit_null']);
    }

    /** @test */
    public function test_sanitize_params_blocks_absolute_urls(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'http_url' => 'http://evil.com',
                'https_url' => 'https://evil.com',
                'ftp_url' => 'ftp://evil.com',
                'file_url' => 'file:///etc/passwd',
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertArrayNotHasKey('http_url', $params);
        $this->assertArrayNotHasKey('https_url', $params);
        $this->assertArrayNotHasKey('ftp_url', $params);
        $this->assertArrayNotHasKey('file_url', $params);
    }

    /** @test */
    public function test_sanitize_params_enforces_max_length(): void
    {
        $longValue = str_repeat('a', 3000); // Exceeds MAX_PARAM_LENGTH (2048)

        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'short' => 'ok',
                'long' => $longValue,
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertSame('ok', $params['short']);
        $this->assertArrayNotHasKey('long', $params);
    }

    /** @test */
    public function test_sanitize_params_rejects_invalid_keys(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'valid_key' => 'value',
                '123invalid' => 'value',
                '_internal' => 'value', // internal prefix
                'valid-key_123' => 'value',
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertSame('value', $params['valid_key']);
        $this->assertSame('value', $params['valid-key_123']);
        $this->assertArrayNotHasKey('123invalid', $params);
        $this->assertArrayNotHasKey('_internal', $params);
    }

    /** @test */
    public function test_sanitize_params_allows_underscore_and_hyphen_in_keys(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'snake_case' => 'value',
                'kebab-case' => 'value',
                'mixed_case-value' => 'value',
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertSame('value', $params['snake_case']);
        $this->assertSame('value', $params['kebab-case']);
        $this->assertSame('value', $params['mixed_case-value']);
        // _method is added by route validation for internal_nav
        $this->assertArrayHasKey('_method', $params);
    }

    /** @test */
    public function test_sanitize_params_handles_nested_arrays(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.chat.completions',
            'data' => [
                'nested' => [
                    'clean' => 'value',
                    'dirty' => '<script>bad</script>',
                ],
                'array' => ['item1', 'item2', 'clean_item'],
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertArrayHasKey('data', $params);
        $this->assertSame('value', $params['data']['nested']['clean']);
        $this->assertArrayNotHasKey('dirty', $params['data']['nested']);
        $this->assertSame(['item1', 'item2', 'clean_item'], $params['data']['array']);
    }

    /** @test */
    public function test_sanitize_params_preserves_primitives(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'string' => 'text',
                'int' => 42,
                'float' => 3.14,
                'bool_true' => true,
                'bool_false' => false,
                'null_val' => null,
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertSame('text', $params['string']);
        $this->assertSame(42, $params['int']);
        $this->assertSame(3.14, $params['float']);
        $this->assertTrue($params['bool_true']);
        $this->assertFalse($params['bool_false']);
        $this->assertNull($params['null_val']);
    }

    /** @test */
    public function test_sanitize_params_rejects_objects(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => [
                'object' => new \stdClass(),
            ],
        ]);

        $this->assertTrue($result['valid']);
        $params = $result['sanitized']['params'];
        $this->assertArrayNotHasKey('object', $params);
    }

    /** @test */
    public function test_meta_preserved_and_sanitized(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'dashboard',
            'params' => ['foo' => 'bar'],
            'meta' => [
                'timestamp' => 1234567890,
                'source' => 'widget-xyz',
                'dirty' => '<bad>',
            ],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertArrayHasKey('meta', $result['sanitized']);
        $this->assertSame(1234567890, $result['sanitized']['meta']['timestamp']);
        $this->assertSame('widget-xyz', $result['sanitized']['meta']['source']);
        $this->assertArrayNotHasKey('dirty', $result['sanitized']['meta']);
    }

    /** @test */
    public function test_helper_create_internal_nav(): void
    {
        $result = $this->service->createInternalNav('hr.dashboard', ['filter' => 'active']);

        $this->assertTrue($result['valid']);
        $this->assertSame('internal_nav', $result['sanitized']['type']);
        $this->assertSame('/hr/dashboard', $result['sanitized']['params']['_route']);
        $this->assertSame('active', $result['sanitized']['params']['filter']);
    }

    /** @test */
    public function test_helper_create_form_submit(): void
    {
        $result = $this->service->createFormSubmit('api.v1.candidates.store', ['name' => 'Test'], 'POST');

        $this->assertTrue($result['valid']);
        $this->assertSame('form_submit', $result['sanitized']['type']);
        $this->assertSame('/api/v1/candidates', $result['sanitized']['params']['_route']);
        $this->assertSame('POST', $result['sanitized']['params']['_method']);
        $this->assertSame('Test', $result['sanitized']['params']['data']['name']);
    }

    /** @test */
    public function test_helper_create_open_widget(): void
    {
        $result = $this->service->createOpenWidget('candidate_card', ['candidate_id' => '123']);

        $this->assertTrue($result['valid']);
        $this->assertSame('open_widget', $result['sanitized']['type']);
        $this->assertSame('candidate_card', $result['sanitized']['params']['_widget']);
        $this->assertSame('123', $result['sanitized']['params']['candidate_id']);
    }

    /** @test */
    public function test_helper_create_close_widget(): void
    {
        $result = $this->service->createCloseWidget('widget-abc');

        $this->assertTrue($result['valid']);
        $this->assertSame('close_widget', $result['sanitized']['type']);
        $this->assertSame('widget-abc', $result['sanitized']['params']['_widget']);
    }

    /** @test */
    public function test_helper_create_internal_event(): void
    {
        $result = $this->service->createInternalEvent('refresh', ['widget' => 'table-1']);

        $this->assertTrue($result['valid']);
        $this->assertSame('internal_event', $result['sanitized']['type']);
        $this->assertSame('refresh', $result['sanitized']['params']['_event']);
        $this->assertSame('table-1', $result['sanitized']['params']['widget']);
    }

    /** @test */
    public function test_batch_validate_actions(): void
    {
        $actions = [
            ['type' => 'internal_nav', 'route' => 'dashboard'],
            ['type' => 'open_widget', 'widget' => 'card'],
            ['type' => 'invalid_type'],
        ];

        $results = $this->service->validateActions($actions);

        $this->assertCount(3, $results);
        $this->assertTrue($results[0]['valid']);
        $this->assertTrue($results[1]['valid']);
        $this->assertFalse($results[2]['valid']);
    }

    /** @test */
    public function test_route_parameter_sanitization_for_url(): void
    {
        $result = $this->service->validateAction([
            'type' => 'internal_nav',
            'route' => 'hr.candidates.show',
            'params' => ['id' => 'candidate-123<script>'],
        ]);

        $this->assertTrue($result['valid']);
        $route = $result['sanitized']['params']['_route'];
        $this->assertStringContainsString('candidate-123', $route);
        $this->assertStringNotContainsString('<script>', $route);
    }

    /** @test */
    public function test_get_whitelisted_routes_returns_array(): void
    {
        $routes = $this->service->getWhitelistedRoutes();

        $this->assertIsArray($routes);
        $this->assertArrayHasKey('dashboard', $routes);
        $this->assertArrayHasKey('api.v1.chat.completions', $routes);
        $this->assertCount(39, $routes); // Total whitelisted routes
    }

    /** @test */
    public function test_get_allowed_action_types_returns_array(): void
    {
        $types = $this->service->getAllowedActionTypes();

        $this->assertIsArray($types);
        $this->assertSame([
            'internal_nav',
            'open_widget',
            'close_widget',
            'form_submit',
            'internal_event',
        ], $types);
    }

    /** @test */
    public function test_form_submit_with_route_params_in_data(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.form-assignments.start',
            'data' => ['form_data' => 'test'],
            'params' => ['processId' => 'proc-123'],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertStringContainsString('/api/v1/hr/processes/proc-123/start', $result['sanitized']['params']['_route']);
        $this->assertArrayHasKey('form_data', $result['sanitized']['params']['data']);
        $this->assertSame('test', $result['sanitized']['params']['data']['form_data']);
    }

    /** @test */
    public function test_form_submit_defaults_to_post_when_no_method(): void
    {
        $result = $this->service->validateAction([
            'type' => 'form_submit',
            'route' => 'api.v1.chat.completions',
            'data' => ['message' => 'Hello'],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame('POST', $result['sanitized']['params']['_method']);
    }

    private function getMinimalAction(string $type): array
    {
        return match ($type) {
            'internal_nav' => ['type' => 'internal_nav', 'route' => 'dashboard'],
            'form_submit' => ['type' => 'form_submit', 'route' => 'api.v1.chat.completions', 'data' => []],
            'open_widget' => ['type' => 'open_widget', 'widget' => 'test_widget'],
            'close_widget' => ['type' => 'close_widget', 'widget' => 'test_widget'],
            'internal_event' => ['type' => 'internal_event', 'event' => 'refresh'],
            default => ['type' => $type],
        };
    }
}