<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Probe the live ProcessMaker V4 instance and configuration.
 *
 * Added after stage was found with no ProcessMaker running while adapter
 * unit tests (Http::fake) were green: unit tests cannot prove a server
 * exists. This command reports config completeness (never secret values)
 * and performs a real HTTP probe:
 *  - token set: authenticated GET /api/1.0/requests?per_page=1
 *  - token unset: unauthenticated GET /api/1.0/status (reachability only)
 *
 * Exit codes: 0 = probe succeeded (and, with --strict, config complete);
 * 1 = config missing base URL, unreachable, auth rejected, or --strict gaps.
 *
 * Usage: php artisan processmaker:health-check [--strict]
 */
class ProcessMakerHealthCheckCommand extends Command
{
    protected $signature = 'processmaker:health-check {--strict : Fail unless enabled=true and all required config is set}';

    protected $description = 'Check ProcessMaker V4 reachability, auth, and configuration completeness';

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('processmaker.base_url', ''), '/');
        $token = config('processmaker.token');
        $enabled = (bool) config('processmaker.enabled', false);
        $processIds = (array) config('processmaker.process_ids', []);

        $required = [
            'base_url' => $baseUrl !== '',
            'token' => ! empty($token),
            'req1.process_id' => ! empty($processIds['req1']['process_id'] ?? null),
            'req1.start_event_node_id' => ! empty($processIds['req1']['start_event_node_id'] ?? null),
            'req2.process_id' => ! empty($processIds['req2']['process_id'] ?? null),
            'req2.start_event_node_id' => ! empty($processIds['req2']['start_event_node_id'] ?? null),
            'enabled' => $enabled,
        ];

        $this->line('ProcessMaker base_url: '.($baseUrl !== '' ? $baseUrl : '(not configured)'));
        $this->line('ProcessMaker enabled:  '.($enabled ? 'yes' : 'no'));
        $this->line('ProcessMaker token:    '.(! empty($token) ? 'set' : '(not configured)'));

        $missing = array_keys(array_filter($required, fn (bool $ok) => ! $ok));
        if ($missing !== []) {
            $this->warn('Missing configuration: '.implode(', ', $missing));
        }

        if ($baseUrl === '') {
            $this->error('ProcessMaker base_url is not configured; set PROCESSMAKER_BASE_URL for this environment.');

            return Command::FAILURE;
        }

        try {
            $request = Http::acceptJson()
                ->timeout((int) config('processmaker.timeout', 15))
                ->connectTimeout((int) config('processmaker.connect_timeout', 5));

            if (! empty($token)) {
                $response = $request->withToken($token)->get($baseUrl.'/api/1.0/requests?per_page=1');
            } else {
                $response = $request->get($baseUrl.'/api/1.0/status');
            }
        } catch (ConnectionException $e) {
            $this->error('ProcessMaker unreachable at '.$baseUrl.': '.$e->getMessage());

            return Command::FAILURE;
        }

        if (! $response->successful()) {
            $this->error('ProcessMaker probe failed with HTTP '.$response->status().' at '.$baseUrl.'.');

            return Command::FAILURE;
        }

        $this->info('ProcessMaker reachable and responding (HTTP '.$response->status().').');

        if ($this->option('strict') && $missing !== []) {
            $this->error('Strict check failed; missing: '.implode(', ', $missing));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
