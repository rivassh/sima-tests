<?php

namespace App\Support;

class AppVersion
{
    public static function current(): string
    {
        $configured = config('app.version');
        if (is_string($configured) && $configured !== '' && $configured !== 'dev') {
            return $configured;
        }

        $git = self::git();
        if ($git !== null) {
            return sprintf('1.1.0-dev.%d+%s', $git['count'], $git['short']);
        }

        return is_string($configured) && $configured !== '' ? $configured : '1.1.0-dev';
    }

    public static function history(int $limit = 20): array
    {
        $git = self::git($limit);

        return $git['history'] ?? [];
    }

    public static function info(int $limit = 20): array
    {
        $git = self::git($limit);

        return [
            'version' => self::current(),
            'commit' => $git['short'] ?? null,
            'count' => $git['count'] ?? null,
            'history' => $git['history'] ?? [],
        ];
    }

    private static function git(int $historyLimit = 0): ?array
    {
        $root = base_path();
        if (! is_dir($root.'/.git')) {
            return null;
        }

        $short = self::run('git rev-parse --short HEAD', $root);
        $count = self::run('git rev-list --count HEAD', $root);
        if ($short === null || $count === null) {
            return null;
        }

        $data = [
            'short' => trim($short),
            'count' => (int) trim($count),
            'history' => [],
        ];

        if ($historyLimit > 0) {
            $limit = max(1, min($historyLimit, 50));
            $log = self::run("git log -n {$limit} --pretty=format:%h|%ad|%s --date=short", $root);
            $history = [];
            foreach (preg_split('/\R/', (string) $log) as $line) {
                if ($line === '') {
                    continue;
                }
                $parts = explode('|', $line, 3);
                $history[] = [
                    'hash' => $parts[0] ?? '',
                    'date' => $parts[1] ?? '',
                    'subject' => $parts[2] ?? '',
                ];
            }
            $data['history'] = $history;
        }

        return $data;
    }

    private static function run(string $command, string $cwd): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($command, $descriptors, $pipes, $cwd);
        if (! is_resource($process)) {
            return null;
        }

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return $code === 0 ? (string) $stdout : null;
    }
}
