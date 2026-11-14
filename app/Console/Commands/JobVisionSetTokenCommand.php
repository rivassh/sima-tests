<?php

namespace App\Console\Commands;

use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\Command;

/**
 * Stores a fresh JobVision employer API bearer token in the cache.
 */
class JobVisionSetTokenCommand extends Command
{
    protected $signature = 'jobvision:set-token
                            {--from-env : Store tokens from the loaded environment (JOBVISION_ACCESS_TOKEN, JOBVISION_REFRESH_TOKEN)}
                            {--access-token= : Access token to store (hidden prompt if not provided)}
                            {--refresh-token= : Refresh token to store (hidden prompt if not provided)}';

    protected $description = 'Securely store JobVision API access and refresh tokens in the configured cache';

    public function handle(JobVisionTokenRepository $repository): int
    {
        $accessToken = $this->option('from-env')
            ? config('services.jobvision.auth_token')
            : ($this->option('access-token') ?: $this->secret('JobVision employer access token'));

        $refreshToken = $this->option('from-env')
            ? config('services.jobvision.refresh_token')
            : ($this->option('refresh-token') ?: $this->secret('JobVision employer refresh token (optional)'));

        if (! $accessToken) {
            $this->error($this->option('from-env')
                ? 'JOBVISION_ACCESS_TOKEN is not configured in the loaded environment.'
                : 'No access token was entered.');

            return self::FAILURE;
        }

        try {
            $repository->setToken($accessToken);

            if ($refreshToken) {
                $repository->setRefreshToken($refreshToken);
            }
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        unset($accessToken, $refreshToken);

        $remaining = $repository->getTokenRemainingTime();
        $this->info($remaining > 0
            ? "Tokens stored securely. Access token expires in approximately {$remaining} second(s)."
            : 'Tokens stored securely. The provider did not expose a readable expiry.');

        return self::SUCCESS;
    }
}
