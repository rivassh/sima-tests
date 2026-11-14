<?php

namespace App\Console\Commands;

use App\Services\Talent\Crawlers\JobVisionTokenRefresher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Manually trigger a JobVision access token refresh and display remaining TTL.
 */
class JobVisionTokensRefreshCommand extends Command
{
    protected $signature = 'jobvision:tokens:refresh';

    protected $description = 'Manually refresh the JobVision access token using the stored refresh token';

    public function handle(JobVisionTokenRefresher $refresher): int
    {
        $this->info('Attempting to refresh JobVision access token...');

        try {
            $newAccessToken = $refresher->forceRefresh();
        } catch (\App\Exceptions\JobVisionTokenExpiredException $e) {
            $this->error('Refresh token is invalid or expired. Please run `php artisan jobvision:set-token` with new credentials.');
            Log::warning('JobVision manual token refresh failed: refresh token invalid/expired');

            return self::FAILURE;
        } catch (\Exception $e) {
            $this->error('Token refresh failed: '.$e->getMessage());
            Log::error('JobVision manual token refresh failed', ['error' => $e->getMessage()]);

            return self::FAILURE;
        }

        if ($newAccessToken === null) {
            $this->error('No refresh token available. Please run `php artisan jobvision:set-token` with a refresh token.');

            return self::FAILURE;
        }

        $remaining = app(\App\Repositories\JobVisionTokenRepository::class)->getTokenRemainingTime();

        $this->info($remaining > 0
            ? "Access token refreshed successfully. Expires in approximately {$remaining} second(s)."
            : 'Access token refreshed successfully. The provider did not expose a readable expiry.');

        return self::SUCCESS;
    }
}