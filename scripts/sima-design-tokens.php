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

// Defaults MUST mirror `config/theme.php` exactly. If you change one,
// change the other in the same commit.
$defaults = [
    'SIMA_THEME_BRAND'        => '#4f46e5',
    'SIMA_THEME_BRAND_SOFT'   => '#eef2ff',
    'SIMA_THEME_BG'           => '#f8fafc',
    'SIMA_THEME_SURFACE'      => '#ffffff',
    'SIMA_THEME_BORDER'       => '#e2e8f0',
    'SIMA_THEME_TEXT'         => '#0f172a',
    'SIMA_THEME_MUTED'        => '#64748b',
    'SIMA_THEME_USER'         => '#4f46e5',
    'SIMA_THEME_SUCCESS'      => '#16a34a',
    'SIMA_THEME_WARNING'      => '#d97706',
    'SIMA_THEME_ERROR'        => '#dc2626',
    'SIMA_THEME_RADIUS'       => '0.5rem',
    'SIMA_THEME_SHADOW'       => '0 1px 3px rgba(15, 23, 42, 0.08), 0 1px 2px rgba(15, 23, 42, 0.06)',
];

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