<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers middleware for API responses.
 *
 * Applies standard security headers:
 * - X-Content-Type-Options: nosniff (prevents MIME-type sniffing)
 * - X-Frame-Options: DENY (prevents clickjacking)
 * - Content-Security-Policy: default-src 'self' (restricts resource loading)
 * - Cache-Control: no-cache (prevents caching of dynamic content)
 * - X-Accel-Buffering: no (disables buffering for SSE/streaming)
 *
 * @package App\Http\Middleware
 */
class SecurityHeadersMiddleware
{
    /**
     * Security headers to apply to all responses.
     *
     * @var array<string, string>
     */
    protected array $headers = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "default-src 'self'",
        'Cache-Control' => 'no-cache',
        'X-Accel-Buffering' => 'no',
    ];

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        foreach ($this->headers as $name => $value) {
            $response->headers->set($name, $value, true);
        }

        return $response;
    }
}