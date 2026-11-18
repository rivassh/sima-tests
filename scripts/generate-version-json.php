<?php
$root = dirname(__DIR__);
$short = trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse --short HEAD 2>/dev/null'));
$count = trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-list --count HEAD 2>/dev/null'));
if ($short === '' || $count === '' || !ctype_digit($count)) {
    fwrite(STDERR, "Unable to read git version info.\n");
    exit(1);
}
$log = (string) shell_exec('git -C '.escapeshellarg($root).' log -n 100 --pretty="format:%h|%ad|%s" --date=short 2>/dev/null');
$history = [];
foreach (preg_split('/\R/', $log) as $line) {
    if ($line === '') continue;
    $parts = explode('|', $line, 3);
    $history[] = [
        'hash' => $parts[0] ?? '',
        'date' => $parts[1] ?? '',
        'subject' => $parts[2] ?? '',
    ];
}
$data = [
    'version' => "1.1.0-dev.{$count}+{$short}",
    'commit' => $short,
    'count' => (int) $count,
    'history' => $history,
];
$out = $root.'/public/version.json';
file_put_contents($out, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo "Generated {$out} ({$data['version']}, ".count($history)." commits)\n";
