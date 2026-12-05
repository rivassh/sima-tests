<?php

use App\Support\AppVersion;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$info = AppVersion::info();

if (empty($info['history'])) {
    fwrite(STDERR, "Unable to read git version info.\n");
    exit(1);
}

$out = $root.'/public/version.json';
file_put_contents($out, json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo "Generated {$out} ({$info['version']}, ".count($info['history'])." commits)\n";
