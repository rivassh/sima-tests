<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Candidate;
use Illuminate\Console\Command;

/**
 * Dispose of expired candidate data per config/retention.php (task-wbs-054).
 *
 * Dry-run by default: reports what would be deleted/stripped. Pass
 * --execute to apply. Archived/rejected rows older than the retention
 * period are hard-deleted; raw_profile payloads older than the raw
 * retention period are stripped (row kept).
 */
class PurgeExpiredCandidatesCommand extends Command
{
    protected $signature = 'candidates:purge-expired {--execute : Actually delete/strip (default is dry-run)}';

    protected $description = 'Purge expired candidate rows / strip raw profiles per retention policy';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $archivedDays = (int) config('retention.candidates.archived_days', 365);
        $rawDays = (int) config('retention.candidates.raw_profile_days', 180);

        $expired = Candidate::query()
            ->whereIn('status', ['archived', 'rejected'])
            ->where('updated_at', '<=', now()->subDays($archivedDays))
            ->get(['id', 'external_id', 'status']);

        $staleRaw = Candidate::query()
            ->whereNotNull('raw_profile')
            ->where('updated_at', '<=', now()->subDays($rawDays))
            ->whereNotIn('id', $expired->modelKeys())
            ->get(['id', 'external_id']);

        $this->info(sprintf(
            '%s Expired archived/rejected candidates: %d; stale raw profiles: %d',
            $execute ? 'Executing purge:' : 'Dry-run (pass --execute to apply):',
            $expired->count(),
            $staleRaw->count(),
        ));

        if (! $execute) {
            return self::SUCCESS;
        }

        foreach ($expired as $candidate) {
            $candidate->delete();
        }
        foreach ($staleRaw as $candidate) {
            $candidate->forceFill(['raw_profile' => null])->saveQuietly();
        }

        $this->info('Retention purge complete.');

        return self::SUCCESS;
    }
}
