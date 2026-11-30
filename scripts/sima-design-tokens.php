#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * sima-design-tokens.php — build-time design-token substitution.
 *
 * Run by `npm run build` (see `package.json` "scripts"."build"). It reads
 * the `SIMA_THEME_*` environment variables (with the same defaults as
 * `config/theme.php`) and writes the resolved values from
 * `resources/css/design-tokens.css.template` into
 * `resources/css/design-tokens.css` (gitignored).
 *
 * Why this exists:
 *   - `config/theme.php` is the runtime single source of truth (read by
 *     `tailwind.config.js` and Blade components via `config('theme.*')`).
 *   - The compiled CSS must reflect the *exact same* values, but CSS cannot
 *     call PHP at runtime, so the values are baked in at build time.
 *   - The `.template` file is committed (placeholders are valid CSS); the
 *     generated file is gitignored so re-running `npm run build` after an
 *     env change produces a clean diff instead of editing tracked files.
 *
 * Usage:
 *   php scripts/sima-design-tokens.php [--check]
 *
 *   --check  do not write; exit 1 if the file would change.
 */

$root = dirname(__DIR__, 1);
$templateFile = $root . '/resources/css/design-tokens.css.template';
$tokensFile = $root . '/resources/css/design-tokens.css';

// Single source of truth: read the resolved tokens straight from
// `config/theme.php` so the build can never drift from the runtime config.
// The script runs standalone (no Laravel), so provide a minimal env() shim
// that mirrors Laravel's env() default behavior for getenv().
if (!function_exists('env')) {
    function env($key, $default = null) {
        $val = getenv($key);
        return ($val === false || $val === '') ? $default : $val;
    }
}

$config = require $root . '/config/theme.php';

// Map theme.php keys (brand, brand_soft, ...) to SIMA_THEME_* placeholder names.
$defaults = [];
foreach ($config as $key => $value) {
    $defaults['SIMA_THEME_' . strtoupper($key)] = $value;
}

$tokens = [];
foreach ($defaults as $var => $default) {
    $val = getenv($var);
    if ($val === false || $val === '') {
        $val = $default;
    }
    $tokens[$var] = $val;
}

// Validate hex / css-value shapes so a typo in .env can't corrupt the build.
$hexPattern = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';
foreach (['SIMA_THEME_BRAND', 'SIMA_THEME_BRAND_SOFT', 'SIMA_THEME_BG',
          'SIMA_THEME_SURFACE', 'SIMA_THEME_BORDER', 'SIMA_THEME_TEXT',
          'SIMA_THEME_MUTED', 'SIMA_THEME_USER', 'SIMA_THEME_SUCCESS',
          'SIMA_THEME_WARNING', 'SIMA_THEME_ERROR'] as $var) {
    if (!preg_match($hexPattern, $tokens[$var])) {
        fwrite(STDERR, "sima-design-tokens: {$var} is not a valid hex color: '{$tokens[$var]}'\n");
        exit(1);
    }
}

if (!is_file($templateFile)) {
    fwrite(STDERR, "sima-design-tokens: template not found: {$templateFile}\n");
    exit(1);
}

$src = file_get_contents($templateFile);
if ($src === false) {
    fwrite(STDERR, "sima-design-tokens: cannot read {$templateFile}\n");
    exit(1);
}

// The template must contain every placeholder we expect to substitute.
foreach ($defaults as $var => $_) {
    if (strpos($src, '__' . $var . '__') === false) {
        fwrite(STDERR, "sima-design-tokens: template is missing placeholder __{$var}__\n");
        exit(1);
    }
}

foreach ($tokens as $var => $value) {
    $placeholder = '__' . $var . '__';
    $src = str_replace($placeholder, $value, $src);
}

// Any leftover placeholders are a bug in this script, not a user error.
$leftover = [];
if (preg_match_all('/__SIMA_THEME_[A-Z_]+__/', $src, $matches)) {
    $leftover = array_unique($matches[0]);
}
if ($leftover) {
    fwrite(STDERR, "sima-design-tokens: unresolved placeholders: " . implode(', ', $leftover) . "\n");
    exit(1);
}

$check = in_array('--check', $argv ?? [], true);

if ($check) {
    if (!is_file($tokensFile)) {
        exit(1);
    }
    $current = file_get_contents($tokensFile);
    exit($current === $src ? 0 : 1);
}

file_put_contents($tokensFile, $src);

echo "sima-design-tokens: wrote design-tokens.css (brand={$tokens['SIMA_THEME_BRAND']})\n";