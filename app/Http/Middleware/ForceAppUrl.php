<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ForceAppUrl
{
    public function handle(Request $request, Closure $next)
    {
        $appUrl = config('app.url');
        $scheme = env('APP_FORCE_SCHEME');

        // APP_FORCE_SCHEME empty => simultaneous mode: both http and https work
        // based on the request scheme; nothing is forced.
        if ($appUrl && in_array($scheme, ['http', 'https'], true)) {
            $parts = parse_url($appUrl);
            $host = $parts['host'] ?? '';
            $port = ! empty($parts['port']) ? ':' . $parts['port'] : '';
            URL::forceRootUrl($scheme . '://' . $host . $port);
        }

        return $next($request);
    }
}
