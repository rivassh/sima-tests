<?php

namespace App\Console\Commands;

use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * JobVisionRefreshTokenCommand
 *
 * Background proactive token refresh loop for the JobVision employer API bearer
 * token. Runs on a scheduler tick (default every 5 minutes) and performs only
 * local expiry math — no live JobVision HTTP call is made during the silent
 * tick.
 *
 * Renewal behavior:
 *   - When the cached token is missing or already expired (remaining <= 0),
 *     renew immediately from the configured/env fallback token.
 *   - When remaining lifetime falls below the configured threshold
 *     (config/services.php `jobvision.token_refresh_threshold`, default 300s),
 *     renew proactively before expiry.
 *   - Otherwise (early-fire prevention) do nothing.
 *
 * The renewal source is the configured/env fallback token read through
 * config('services.jobvision.auth_token') and persisted via
 * JobVisionTokenRepository::setToken().
 */
class JobVisionRefreshTokenCommand extends Command
{
    protected $signature = 'jobvision:token:refresh';

    protected $description = 'Proactively refresh the JobVision bearer token before it expires';

    public function handle(JobVisionTokenRepository $repository): int
    {
        $threshold = (int) config('services.jobvision.token_refresh_threshold', 300);
        $remaining = $repository->getTokenRemainingTime();

        if ($remaining > 0 && $remaining >= $threshold) {
            $this->info("JobVision token still valid for {$remaining} second(s); no refresh needed (threshold: {$threshold}s).");

            return self::SUCCESS;
        }

        $fallback = config('services.jobvision.auth_token');

        if (! is_string($fallback) || $fallback === '') {
            $this->error('JOBVISION_AUTH_TOKEN is not configured; cannot refresh JobVision token.');
            Log::warning('JobVision token refresh skipped: JOBVISION_AUTH_TOKEN is not configured.');

            return self::FAILURE;
        }

        try {
            $repository->setToken($fallback);
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());
            Log::warning('JobVision token refresh failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $refreshed = $repository->getTokenRemainingTime();
        $this->info($refreshed > 0
            ? "JobVision token refreshed from configured fallback. Expires in approximately {$refreshed} second(s)."
            : 'JobVision token refreshed from configured fallback. The provider did not expose a readable expiry.');

        return self::SUCCESS;
    }
}
