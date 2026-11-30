<?php

declare(strict_types=1);

/**
 * SIMA Design System — theme tokens (single source of truth).
 *
 * Every token may be overridden through the matching `SIMA_THEME_*`
 * environment variable. Defaults follow the logo-derived sage brand
 * (`#315F44`).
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
    'brand'       => env('SIMA_THEME_BRAND', '#315F44'),
    'brand_soft'  => env('SIMA_THEME_BRAND_SOFT', '#EAF1E3'),
    'bg'          => env('SIMA_THEME_BG', '#F7F9F6'),
    'surface'     => env('SIMA_THEME_SURFACE', '#FFFFFF'),
    'border'      => env('SIMA_THEME_BORDER', '#DFE5D9'),

    /*
    ---------------------------------------------------------------------------
    | Text
    ---------------------------------------------------------------------------
    */
    'text'   => env('SIMA_THEME_TEXT', '#293E34'),
    'muted'  => env('SIMA_THEME_MUTED', '#62705C'),
    'user'   => env('SIMA_THEME_USER', '#315F44'),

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