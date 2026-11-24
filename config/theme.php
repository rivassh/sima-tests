<?php

declare(strict_types=1);

/**
 * SIMA Design System — theme tokens (single source of truth).
 *
 * Every token may be overridden through the matching `SIMA_THEME_*`
 * environment variable. Defaults follow the Indigo-600 (`#4f46e5`) brand
 * that the majority of existing Blade views already use.
 *
 * Consumed at two points:
 *   - Runtime: Laravel config cache (`php artisan config:clear` / `cache:clear`
 *     invalidate the cached `env()` lookups so overrides take effect).
 *   - Build time: `scripts/sima-design-tokens.php` requires this file and
 *     writes the resolved values into `resources/css/design-tokens.css`
 *     (and the Tailwind token JSON) so the compiled CSS / Tailwind classes
 *     track the exact same tokens.
 *
 * @return array<string, string>
 */
return [
    /*
    ---------------------------------------------------------------------------
    | Brand & surfaces
    ---------------------------------------------------------------------------
    */
    'brand'       => env('SIMA_THEME_BRAND', '#4f46e5'),
    'brand_soft'  => env('SIMA_THEME_BRAND_SOFT', '#eef2ff'),
    'bg'          => env('SIMA_THEME_BG', '#f8fafc'),
    'surface'     => env('SIMA_THEME_SURFACE', '#ffffff'),
    'border'      => env('SIMA_THEME_BORDER', '#e2e8f0'),

    /*
    ---------------------------------------------------------------------------
    | Text
    ---------------------------------------------------------------------------
    */
    'text'   => env('SIMA_THEME_TEXT', '#0f172a'),
    'muted'  => env('SIMA_THEME_MUTED', '#64748b'),
    'user'   => env('SIMA_THEME_USER', '#4f46e5'),

    /*
    ---------------------------------------------------------------------------
    | Status
    ---------------------------------------------------------------------------
    */
    'success' => env('SIMA_THEME_SUCCESS', '#16a34a'),
    'warning' => env('SIMA_THEME_WARNING', '#d97706'),
    'error'   => env('SIMA_THEME_ERROR', '#dc2626'),

    /*
    ---------------------------------------------------------------------------
    | Layout
    ---------------------------------------------------------------------------
    */
    'radius' => env('SIMA_THEME_RADIUS', '0.5rem'),
    'shadow' => env(
        'SIMA_THEME_SHADOW',
        '0 1px 3px rgba(15, 23, 42, 0.08), 0 1px 2px rgba(15, 23, 42, 0.06)'
    ),
];