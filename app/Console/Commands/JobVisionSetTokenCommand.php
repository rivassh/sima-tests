<?php

namespace App\Console\Commands;

use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\Command;

/**
 * Stores a fresh JobVision employer API bearer token in the cache.
 */
class JobVisionSetTokenCommand extends Command
{
    protected $signature = 'jobvision:set-token {--from-env : Store JOBVISION_AUTH_TOKEN from the loaded environment}';

    protected $description = 'Securely store a JobVision API bearer token in the configured cache';

    public function handle(JobVisionTokenRepository $repository): int
    {
        $token = $this->option('from-env')
            ? config('services.jobvision.auth_token')
            : $this->secret('JobVision employer bearer token');

        if (! $token) {
            $this->error($this->option('from-env')
                ? 'JOBVISION_AUTH_TOKEN is not configured in the loaded environment.'
                : 'No token was entered.');

            return self::FAILURE;
        }

        try {
            $repository->setToken($token);
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        unset($token);

        $remaining = $repository->getTokenRemainingTime();
        $this->info($remaining > 0
            ? "Token stored securely. Expires in approximately {$remaining} minute(s)."
            : 'Token stored securely. The provider did not expose a readable expiry.');

        return self::SUCCESS;
    }
}
