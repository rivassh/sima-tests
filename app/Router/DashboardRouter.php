<?php

namespace App\Router;

use App\Http\Controllers\Candidate\CandidatesController;
use App\Http\Controllers\Crawler\CrawlerController;
use App\Http\Controllers\Search\SearchController;

/**
 * ســـیــمـا Operations Dashboard Router.
 *
 * Handles routing for Phase 5 dashboard endpoints:
 * - Candidate directory and management
 * - Crawler operational panel
 * - ES-backed search interface
 *
 * @package App\Router
 */
class DashboardRouter
{
    /** @var array<string, array{controller: string, method: string}> */
    protected static array $routes = [
        // Candidates
        'GET /dashboard/candidates' => [CandidatesController::class, 'index'],
        'GET /dashboard/candidates/pipeline' => [CandidatesController::class, 'pipeline'],
        'GET /dashboard/candidates/stats' => [CandidatesController::class, 'stats'],
        'GET /dashboard/candidates/{id}' => [CandidatesController::class, 'show'],
        'POST /dashboard/candidates' => [CandidatesController::class, 'store'],
        'PUT /dashboard/candidates/{id}' => [CandidatesController::class, 'update'],
        'DELETE /dashboard/candidates/{id}' => [CandidatesController::class, 'destroy'],
        'POST /dashboard/candidates/{id}/notes' => [CandidatesController::class, 'addNote'],
        'GET /dashboard/candidates/{id}/notes' => [CandidatesController::class, 'notes'],

        // Crawlers
        'GET /dashboard/crawlers' => [CrawlerController::class, 'index'],
        'GET /dashboard/crawlers/status' => [CrawlerController::class, 'status'],
        'GET /dashboard/crawlers/recent' => [CrawlerController::class, 'recent'],
        'POST /dashboard/crawlers/{source}/trigger' => [CrawlerController::class, 'trigger'],
        'POST /dashboard/crawlers/{source}/enable' => [CrawlerController::class, 'enable'],
        'POST /dashboard/crawlers/{source}/disable' => [CrawlerController::class, 'disable'],

        // Search
        'GET /dashboard/search' => [SearchController::class, 'search'],
        'GET /dashboard/search/autocomplete' => [SearchController::class, 'autocomplete'],
        'GET /dashboard/search/facets' => [SearchController::class, 'facets'],
        'GET /dashboard/search/popular' => [SearchController::class, 'popular'],
        'GET /dashboard/search/{id}' => [SearchController::class, 'get'],
    ];

    /**
     * Get all routes for the dashboard.
     *
     * @return array<string, array{controller: string, method: string}>
     */
    public static function getRoutes(): array
    {
        $normalized = [];
        foreach (self::$routes as $pattern => $route) {
            $normalized[$pattern] = [
                'controller' => $route[0],
                'method' => $route[1],
            ];
        }
        return $normalized;
    }

    /**
     * Get routes for a specific controller.
     *
     * @param string $controller
     * @return array<string, array{controller: string, method: string}>
     */
    public static function getRoutesForController(string $controller): array
    {
        $controllerRoutes = [];
        foreach (self::$routes as $pattern => $route) {
            $routeNormalized = [
                'controller' => $route[0],
                'method' => $route[1],
            ];
            if (is_a($routeNormalized['controller'], \App\Contracts\Http\Controller::class, true) ||
                $routeNormalized['controller'] === $controller) {
                $controllerRoutes[$pattern] = $routeNormalized;
            }
        }
        return $controllerRoutes;
    }

    /**
     * Dispatch a request to the appropriate controller.
     *
     * @param string $method HTTP method
     * @param string $path Request path
     * @param array<string, mixed> $params Route params
     * @return mixed Response data
     * @throws \Exception If route not found
     */
    public static function dispatch(string $method, string $path, array $params = []): mixed
    {
        $key = "{$method} {$path}";

        foreach (self::$routes as $pattern => $route) {
            $patternKey = explode(' ', $pattern)[0];
            $patternPath = explode(' ', $pattern)[1];

            if ($patternKey !== $method) {
                continue;
            }

            $result = self::matchPath($patternPath, $path);
            if ($result !== null) {
                $params = array_merge($params, $result);
                $routeNormalized = [
                    'controller' => $route[0],
                    'method' => $route[1],
                ];
                /** @var \App\Http\Controllers\Controller $controller */
                $controller = new $routeNormalized['controller']();
                $methodName = $routeNormalized['method'];
                return $controller->$methodName($params);
            }
        }

        throw new \Exception("Route not found for {$method} {$path}");
    }

    /**
     * Match a path pattern against a request path.
     *
     * @param string $pattern
     * @param string $path
     * @return array<string, string>|null Matched params or null
     */
    protected static function matchPath(string $pattern, string $path): ?array
    {
        $patternParts = explode('/', trim($pattern, '/'));
        $pathParts = explode('/', trim($path, '/'));

        if (count($patternParts) !== count($pathParts)) {
            return null;
        }

        $params = [];
        for ($i = 0; $i < count($patternParts); $i++) {
            if (preg_match('/^\{(.+)\}$/', $patternParts[$i], $matches)) {
                $params[$matches[1]] = $pathParts[$i];
            } elseif ($patternParts[$i] !== $pathParts[$i]) {
                return null;
            }
        }

        return $params;
    }
}