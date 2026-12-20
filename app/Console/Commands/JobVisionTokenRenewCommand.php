<?php

namespace App\Console\Commands;

use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * JobVisionTokenRenewCommand
 *
 * Triggers the Playwright-based JobVision token renewal running inside the
 * `blackbox-tests/sima-blackbox-tests/` git submodule. The Playwright spec logs
 * into https://employer.jobvision.ir, reads access_token + refresh_token from
 * browser storage (localStorage/sessionStorage), and prints them as JSON to
 * stdout. This command captures that JSON and persists the tokens into Redis
 * cache via JobVisionTokenRepository.
 *
 * Token values are never logged.
 */
class JobVisionTokenRenewCommand extends Command
{
    protected $signature = 'jobvision:token:renew';

    protected $description = 'Renew JobVision bearer token via Playwright submodule (blackbox-tests)';

    private const COMPOSE_FILE = 'blackbox-tests/sima-blackbox-tests/compose.yaml';

    public function handle(JobVisionTokenRepository $repository): int
    {
        $composeFile = base_path(self::COMPOSE_FILE);

        if (! file_exists($composeFile)) {
            $this->error('Compose file not found: ' . self::COMPOSE_FILE);
            Log::error('JobVision token renew failed: compose file not found', [
                'file' => self::COMPOSE_FILE,
            ]);

            return self::FAILURE;
        }

        $process = Process::fromShellCommandLine(sprintf(
            'docker compose -f %s run --rm tester',
            $composeFile
        ))->setTimeout(300);

        $this->info('Running Playwright token renewal via blackbox-tests submodule...');

        try {
            $process->run(function ($type, $buffer) {
                $this->output->write($buffer);
            });
        } catch (ProcessFailedException $e) {
            $this->error('Playwright token renewal failed: ' . $e->getMessage());
            Log::error('JobVision token renew failed: playwright exited non-zero', [
                'exit_code' => $process->getExitCode(),
                'error_output' => $process->getErrorOutput(),
            ]);

            return self::FAILURE;
        }

        $output = trim($process->getOutput());
        $tokens = $this->parseTokenOutput($output);

        if ($tokens === null) {
            $this->error('No tokens returned by Playwright token renewal.');
            Log::warning('JobVision token renew failed: no tokens in playwright output');

            return self::FAILURE;
        }

        if (isset($tokens['access_token']) && is_string($tokens['access_token'])) {
            $repository->setToken($tokens['access_token']);
        }

        if (isset($tokens['refresh_token']) && is_string($tokens['refresh_token'])) {
            $repository->setRefreshToken($tokens['refresh_token']);
        }

        $remaining = $repository->getTokenRemainingTime();
        $this->info($remaining > 0
            ? "JobVision tokens renewed via Playwright. Access token expires in approximately {$remaining} second(s)."
            : 'JobVision tokens renewed via Playwright. The provider did not expose a readable expiry.');

        return self::SUCCESS;
    }

    /**
     * Parse JSON token object from Playwright stdout output.
     *
     * @return array|null
     */
    private function parseTokenOutput(string $output): ?array
    {
        // The Playwright spec prints a single JSON object to stdout. It may be
        // embedded among other console output, so scan each line for a JSON
        // object that contains access_token.
        foreach (explode("\n", $output) as $line) {
            $line = trim($line);
            if ($line === '' || ! str_starts_with($line, '{')) {
                continue;
            }

            $decoded = json_decode($line, true);
            if (is_array($decoded) && isset($decoded['access_token'])) {
                return $decoded;
            }
        }

        return null;
    }
}
