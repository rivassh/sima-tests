<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\ScreeningResult;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatMessage;
use Illuminate\Console\Command;

/**
 * Dispose of expired data per config/retention.php (task-wbs-054).
 *
 * Dry-run by default: reports what would be deleted/stripped. Pass
 * --execute to apply. Archived/rejected candidates older than the retention
 * period are hard-deleted; raw_profile payloads older than the raw
 * retention period are stripped (row kept); screening results and chat
 * conversations older than their configured periods are deleted.
 */
class PurgeExpiredCandidatesCommand extends Command
{
    protected $signature = 'candidates:purge-expired {--execute : Actually delete/strip (default is dry-run)}';

    protected $description = 'Purge expired data per retention policy: candidates, raw profiles, screening results, chat history';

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

        $screeningDays = config('retention.screening_results.days');
        $expiredScreenings = is_numeric($screeningDays)
            ? ScreeningResult::query()
                ->where('updated_at', '<=', now()->subDays((int) $screeningDays))
                ->get(['id'])
            : collect();

        $chatDays = config('retention.chat_history.days');
        $expiredConversations = is_numeric($chatDays)
            ? ChatConversation::query()
                ->where('updated_at', '<=', now()->subDays((int) $chatDays))
                ->get(['id'])
            : collect();

        $this->info($execute ? 'Executing purge:' : 'Dry-run (pass --execute to apply):');
        $this->line(sprintf('Expired archived/rejected candidates: %d', $expired->count()));
        $this->line(sprintf('Stale raw profiles: %d', $staleRaw->count()));
        $this->line(sprintf('Expired screening results: %d', $expiredScreenings->count()));
        $this->line(sprintf('Expired chat conversations: %d', $expiredConversations->count()));

        if (! $execute) {
            return self::SUCCESS;
        }

        foreach ($expired as $candidate) {
            $candidate->delete();
        }
        foreach ($staleRaw as $candidate) {
            $candidate->forceFill(['raw_profile' => null])->saveQuietly();
        }

        $screeningIds = $expiredScreenings->modelKeys();
        if ($screeningIds !== []) {
            ScreeningResult::query()->whereKey($screeningIds)->delete();
        }

        $conversationIds = $expiredConversations->modelKeys();
        if ($conversationIds !== []) {
            ChatMessage::query()->whereIn('conversation_id', $conversationIds)->delete();
            ChatConversation::query()->whereKey($conversationIds)->delete();
        }

        $this->info('Retention purge complete.');

        return self::SUCCESS;
    }
}
