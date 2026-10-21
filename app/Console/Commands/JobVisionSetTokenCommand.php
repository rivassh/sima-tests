<?php

namespace App\Console\Commands;

use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\Command;

/**
 * Stores a fresh JobVision employer API bearer token in the cache.
 */
class JobVisionSetTokenCommand extends Command
{
    protected $signature = 'jobvision:set-token {token?}';

    protected $description = 'Set the JobVision API bearer token (read from the argument or JOBVISION_AUTH_TOKEN)';

    public function handle(JobVisionTokenRepository $repository): int
    {
        $token = $this->argument('token') ?: config('services.jobvision.auth_token');

        if (! $token) {
            $this->error('No token provided. Pass it as an argument or set JOBVISION_AUTH_TOKEN in .env');

            return self::FAILURE;
        }

        $repository->setToken($token);

        $remaining = $repository->getTokenRemainingTime();
        $this->info($remaining > 0
            ? "Token stored. Valid for approximately {$remaining} minute(s)."
            : 'Token stored.');

        return self::SUCCESS;
    }
}
