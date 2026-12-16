<?php

namespace App\Services\UI;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * SafeWidgetActionService provides a whitelist-based validator for widget actions.
 *
 * Only the following action types are allowed:
 * - internal_nav: Navigate within the SPA (pushState + event)
 * - open_widget: Open a named widget/component
 * - close_widget: Close a widget by ID
 * - form_submit: Submit a form to a whitelisted endpoint
 * - internal_event: Emit an internal event (e.g., refresh, filter_change)
 *
 * All actions are validated against route whitelists and parameter sanitization
 * to prevent open redirect, SSRF, and injection attacks.
 */
class SafeWidgetActionService
{
    /**
     * Allowed action types.
     */
    public const ALLOWED_ACTION_TYPES = [
        'internal_nav',
        'open_widget',
        'close_widget',
        'form_submit',
        'internal_event',
    ];

    /**
     * Whitelisted routes for internal_nav and form_submit actions.
     * These are the ONLY routes widgets may navigate to or submit to.
     */
    protected const ROUTE_WHITELIST = [
        // Navigation routes (internal_nav)
        'dashboard' => '/dashboard',
        'chat' => '/chat',
        'hr.dashboard' => '/hr/dashboard',
        'hr.candidates.index' => '/hr/candidates',
        'hr.candidates.show' => '/hr/candidates/{id}',
        'hr.jobs.index' => '/hr/jobs',
        'hr.linkedin-sources' => '/hr/linkedin-sources',
        'admin.index' => '/admin',
        'profile.show' => '/profile',
        'chat.conversations' => '/chat/conversations',

        // API endpoints (form_submit)
        'api.v1.candidates.store' => '/api/v1/candidates',
        'api.v1.candidates.update' => '/api/v1/candidates/{id}',
        'api.v1.jobs.store' => '/api/v1/hr/jobs',
        'api.v1.jobs.update' => '/api/v1/hr/jobs/{id}',
        'api.v1.form-assignments.store' => '/api/v1/hr/form-assignments',
        'api.v1.form-assignments.update' => '/api/v1/hr/form-assignments/{id}',
        'api.v1.form-assignments.send' => '/api/v1/hr/form-assignments/{id}/send',
        'api.v1.form-assignments.start' => '/api/v1/hr/processes/{processId}/start',
        'api.v1.form-assignments.documents' => '/api/v1/hr/form-assignments/{assignmentId}/documents',
        'api.v1.chat.completions' => '/api/v1/chat/completions',
        'api.v1.chat.query' => '/api/v1/chat/query',
        'api.v1.chat.collect' => '/api/v1/chat/collect',
        'api.v1.talent.screen' => '/api/v1/talent/screen',
        'api.v1.talent.shortlist-top' => '/api/v1/talent/shortlist-top',
        'api.v1.assessments.store' => '/api/v1/assessments',
        'api.v1.assessments.update' => '/api/v1/assessments/{candidateId}',
        'api.v1.assessments.schedule' => '/api/v1/assessments/shortlist/{shortlist}/schedule',
        'api.v1.assessments.schedule.template' => '/api/v1/assessments/shortlist/{shortlist}/schedule/template',
        'api.v1.ats.job-posts.store' => '/api/v1/ats/job-posts',
        'api.v1.ats.job-posts.screen' => '/api/v1/ats/job-posts/{id}/screen/{applicationId}',
        'api.v1.ats.job-posts.screen-all' => '/api/v1/ats/job-posts/{id}/screen-all',
        'api.v1.ats.job-posts.shortlist' => '/api/v1/ats/job-posts/{id}/shortlist',
        'api.v1.ats.job-posts.import' => '/api/v1/ats/job-posts/{id}/import/{source}',
        'api.v1.generative-ui.dashboard-schema' => '/api/v1/generative-ui/dashboard-schema',
        'api.v1.search.candidates' => '/api/v1/search/candidates',
        'api.v1.search.autocomplete' => '/api/v1/search/autocomplete',
        'api.v1.search.facets' => '/api/v1/search/facets',
        'api.v1.search.popular' => '/api/v1/search/popular',
        'api.v1.search.dashboard-stats' => '/api/v1/search/dashboard-stats',
    ];

    /**
     * Allowed HTTP methods per action type.
     */
    protected const ALLOWED_METHODS = [
        'internal_nav' => ['GET'],
        'open_widget' => ['GET'],
        'close_widget' => [],
        'form_submit' => ['POST', 'PUT', 'PATCH', 'DELETE'],
        'internal_event' => [],
    ];

    /**
     * Maximum allowed parameter length.
     */
    protected const MAX_PARAM_LENGTH = 2048;

    /**
     * Characters not allowed in sanitized parameters.
     */
    protected const FORBIDDEN_CHARS = [
        '<', '>', '"', "'", '&', '\0', '\r', '\n',
        'javascript:', 'data:', 'vbscript:',
        '../', '..\\',  // Path traversal
    ];

    /**
     * Validate and sanitize a widget action.
     *
     * @param array<string, mixed> $action The action payload from widget
     * @return array{valid: bool, sanitized: array|null, error: string|null}
     */
    public function validateAction(array $action): array
    {
        // 1. Check action type exists and is allowed
        if (!isset($action['type']) || !is_string($action['type'])) {
            return $this->failure('Action type is required and must be a string');
        }

        $type = $action['type'];
        if (!in_array($type, self::ALLOWED_ACTION_TYPES, true)) {
            return $this->failure("Action type '{$type}' is not allowed. Allowed: " . implode(', ', self::ALLOWED_ACTION_TYPES));
        }

        // 2. Validate required fields per action type
        $validation = $this->validateActionFields($type, $action);
        if (!$validation['valid']) {
            return $validation;
        }

        // 3. Extract route parameters before sanitization (for internal_nav and form_submit)
        $routeParams = [];
        if (in_array($type, ['internal_nav', 'form_submit'], true) && isset($action['route'])) {
            $routePattern = self::ROUTE_WHITELIST[$action['route']] ?? '';
            preg_match_all('/\{([^}]+)\}/', $routePattern, $matches);
            $requiredParams = $matches[1] ?? [];
            foreach ($requiredParams as $param) {
                if (isset($action['params'][$param])) {
                    $routeParams[$param] = $action['params'][$param];
                }
            }
        }

        // 4. Sanitize parameters
        $sanitizedParams = $this->sanitizeParams($action['params'] ?? []);

        // 5. Validate route for navigation/submit actions
        if (in_array($type, ['internal_nav', 'form_submit'], true)) {
            $routeValidation = $this->validateRoute($type, $action['route'] ?? '', $sanitizedParams, $action, $routeParams);
            if (!$routeValidation['valid']) {
                return $routeValidation;
            }
            $sanitizedParams['_route'] = $routeValidation['route'];
            $sanitizedParams['_method'] = $routeValidation['method'];
        }

        // Include form data for form_submit actions
        if ($type === 'form_submit' && isset($action['data']) && is_array($action['data'])) {
            $sanitizedParams['data'] = $this->sanitizeParams($action['data']);
        }

        // 5. Validate widget name for open/close actions
        if (in_array($type, ['open_widget', 'close_widget'], true)) {
            $widgetValidation = $this->validateWidgetName($action['widget'] ?? '');
            if (!$widgetValidation['valid']) {
                return $widgetValidation;
            }
            $sanitizedParams['_widget'] = $widgetValidation['widget'];
        }

        // 6. Validate event name for internal_event
        if ($type === 'internal_event') {
            $eventValidation = $this->validateEventName($action['event'] ?? '');
            if (!$eventValidation['valid']) {
                return $eventValidation;
            }
            $sanitizedParams['_event'] = $eventValidation['event'];
        }

        // Build sanitized action
        $sanitizedAction = [
            'type' => $type,
            'params' => $sanitizedParams,
        ];

        // Preserve optional metadata
        if (isset($action['meta']) && is_array($action['meta'])) {
            $sanitizedAction['meta'] = $this->sanitizeParams($action['meta']);
        }

        return [
            'valid' => true,
            'sanitized' => $sanitizedAction,
            'error' => null,
        ];
    }

    /**
     * Validate required fields for specific action type.
     */
    protected function validateActionFields(string $type, array $action): array
    {
        $required = match ($type) {
            'internal_nav' => ['route'],
            'form_submit' => ['route', 'data'],
            'open_widget' => ['widget'],
            'close_widget' => ['widget'],
            'internal_event' => ['event'],
            default => [],
        };

        foreach ($required as $field) {
            if (!isset($action[$field]) || (is_string($action[$field]) && trim($action[$field]) === '')) {
                return $this->failure("Action type '{$type}' requires field '{$field}'");
            }
        }

        // Validate data is array for form_submit
        if ($type === 'form_submit' && isset($action['data']) && !is_array($action['data'])) {
            return $this->failure("Action type 'form_submit' requires 'data' to be an array");
        }

        // Validate method if provided for form_submit
        if ($type === 'form_submit' && isset($action['method'])) {
            $method = strtoupper($action['method']);
            if (!in_array($method, self::ALLOWED_METHODS['form_submit'], true)) {
                return $this->failure("HTTP method '{$method}' not allowed for form_submit. Allowed: " . implode(', ', self::ALLOWED_METHODS['form_submit']));
            }
        }

        return ['valid' => true];
    }

    /**
     * Validate route against whitelist and resolve URL.
     */
    protected function validateRoute(string $type, string $routeName, array &$params, array $action, array $routeParams = []): array
    {
        if (!isset(self::ROUTE_WHITELIST[$routeName])) {
            return $this->failure("Route '{$routeName}' is not whitelisted for {$type}");
        }

        $routePattern = self::ROUTE_WHITELIST[$routeName];

        // Extract route parameters from pattern (e.g., {id}, {assignmentId})
        preg_match_all('/\{([^}]+)\}/', $routePattern, $matches);
        $requiredParams = $matches[1] ?? [];

        // Check required route parameters are provided (from pre-extracted routeParams)
        foreach ($requiredParams as $param) {
            if (!isset($routeParams[$param]) || $routeParams[$param] === '') {
                return $this->failure("Route '{$routeName}' requires parameter '{$param}'");
            }
        }

        // Build URL with parameters
        $url = $routePattern;
        foreach ($requiredParams as $param) {
            $url = str_replace("{{$param}}", $this->sanitizeForUrl($routeParams[$param]), $url);
        }

        // Remove any remaining unfilled parameters (shouldn't happen if validation passed)
        $url = preg_replace('/\{[^}]+\}/', '', $url);

        $method = 'GET';
        if ($type === 'form_submit') {
            $method = isset($action['method']) ? strtoupper($action['method']) : 'POST';
        }
        // _method param is only relevant for form_submit, ignore for internal_nav

        if (!in_array($method, self::ALLOWED_METHODS[$type], true)) {
            return $this->failure("Method '{$method}' not allowed for {$type}");
        }

        return [
            'valid' => true,
            'route' => $url,
            'method' => $method,
        ];
    }

    /**
     * Validate widget name against registry.
     */
    protected function validateWidgetName(string $widgetName): array
    {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $widgetName)) {
            return $this->failure("Invalid widget name format. Must start with letter, contain only alphanumeric, underscore, hyphen");
        }

        // Check if widget exists in registry (optional - allows future widgets)
        // if (!WidgetRegistry::has($widgetName)) {
        //     return $this->failure("Widget '{$widgetName}' not found in registry");
        // }

        return ['valid' => true, 'widget' => $widgetName];
    }

    /**
     * Validate internal event name.
     */
    protected function validateEventName(string $eventName): array
    {
        $allowedEvents = [
            'refresh',
            'filter_change',
            'sort_change',
            'page_change',
            'selection_change',
            'widget_ready',
            'widget_error',
            'form_validated',
            'modal_open',
            'modal_close',
            'sidebar_toggle',
            'theme_change',
            'language_change',
        ];

        if (!in_array($eventName, $allowedEvents, true)) {
            return $this->failure("Event '{$eventName}' not allowed. Allowed: " . implode(', ', $allowedEvents));
        }

        return ['valid' => true, 'event' => $eventName];
    }

    /**
     * Sanitize parameters recursively.
     */
    protected function sanitizeParams(array $params): array
    {
        $sanitized = [];
        foreach ($params as $key => $value) {
            // Sanitize key
            $cleanKey = $this->sanitizeKey($key);
            if ($cleanKey === null) {
                continue; // Skip invalid keys
            }

            // Sanitize value - skip if value was rejected (sanitizeValue returns null for non-null input)
            $cleanValue = $this->sanitizeValue($value);
            if ($cleanValue === null && $value !== null) {
                continue; // Skip rejected values (but preserve explicit null)
            }
            $sanitized[$cleanKey] = $cleanValue;
        }
        return $sanitized;
    }

    /**
     * Sanitize a parameter key.
     */
    protected function sanitizeKey(string $key): ?string
    {
        // Allow numeric keys (for array indices)
        if (ctype_digit($key)) {
            return $key;
        }
        // Only allow alphanumeric, underscore, hyphen
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $key)) {
            return null;
        }
        // Prevent internal keys (but allow _method and _route)
        if (str_starts_with($key, '_') && $key !== '_method' && $key !== '_route') {
            return null;
        }
        return $key;
    }

    /**
     * Sanitize a parameter value.
     */
    protected function sanitizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            // Length check
            if (strlen($value) > self::MAX_PARAM_LENGTH) {
                return null;
            }

            // Check for forbidden patterns
            $lower = strtolower($value);
            foreach (self::FORBIDDEN_CHARS as $forbidden) {
                if (str_contains($lower, strtolower($forbidden))) {
                    return null;
                }
            }

            // Additional checks for URL-like strings
            if (preg_match('/^(https?|ftp|file):\/\//i', $value)) {
                return null; // Block absolute URLs
            }

            // Strip null bytes and control characters
            $value = str_replace(["\0", "\r", "\n", "\t"], '', $value);

            return $value;
        }

        if (is_array($value)) {
            return $this->sanitizeParams($value);
        }

        // Preserve numeric, boolean, and null values
        if (is_numeric($value) || is_bool($value) || $value === null) {
            return $value;
        }

        // Reject objects, resources, etc.
        return null;
    }

    /**
     * Sanitize value for URL interpolation.
     */
    protected function sanitizeForUrl(string $value): string
    {
        // Only allow alphanumeric, hyphen, underscore for route params
        return preg_replace('/[^a-zA-Z0-9_-]/', '', $value);
    }

    /**
     * Get whitelisted routes (for debugging/documentation).
     */
    public function getWhitelistedRoutes(): array
    {
        return self::ROUTE_WHITELIST;
    }

    /**
     * Get allowed action types.
     */
    public function getAllowedActionTypes(): array
    {
        return self::ALLOWED_ACTION_TYPES;
    }

    /**
     * Helper to create failure response.
     */
    protected function failure(string $message): array
    {
        return [
            'valid' => false,
            'sanitized' => null,
            'error' => $message,
        ];
    }

    /**
     * Process multiple actions (batch validation).
     *
     * @param array<int, array<string, mixed>> $actions
     * @return array<int, array{valid: bool, sanitized: array|null, error: string|null}>
     */
    public function validateActions(array $actions): array
    {
        $results = [];
        foreach ($actions as $action) {
            $results[] = $this->validateAction($action);
        }
        return $results;
    }

    /**
     * Create a safe internal navigation action.
     */
    public function createInternalNav(string $routeName, array $params = []): array
    {
        return $this->validateAction([
            'type' => 'internal_nav',
            'route' => $routeName,
            'params' => $params,
        ]);
    }

    /**
     * Create a safe form submit action.
     */
    public function createFormSubmit(string $routeName, array $data, string $method = 'POST'): array
    {
        return $this->validateAction([
            'type' => 'form_submit',
            'route' => $routeName,
            'data' => $data,
            'method' => $method,
        ]);
    }

    /**
     * Create a safe open widget action.
     */
    public function createOpenWidget(string $widgetName, array $props = []): array
    {
        return $this->validateAction([
            'type' => 'open_widget',
            'widget' => $widgetName,
            'params' => $props,
        ]);
    }

    /**
     * Create a safe close widget action.
     */
    public function createCloseWidget(string $widgetId): array
    {
        return $this->validateAction([
            'type' => 'close_widget',
            'widget' => $widgetId,
        ]);
    }

    /**
     * Create a safe internal event action.
     */
    public function createInternalEvent(string $eventName, array $data = []): array
    {
        return $this->validateAction([
            'type' => 'internal_event',
            'event' => $eventName,
            'params' => $data,
        ]);
    }
}