<?php

namespace App\Observers;

use App\Models\Candidate;
use App\Services\Search\CandidateIndexer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps `sima_candidates` in sync with the `candidates` table.
 *
 * Writes are best-effort: search must never break the HR workflow, so any
 * Elasticsearch failure is swallowed after logging. Disable entirely with
 * `ELASTICSEARCH_SYNC_ENABLED=false`.
 *
 * @package App\Observers
 */
class CandidateObserver
{
    public function __construct(private readonly CandidateIndexer $indexer)
    {
    }

    /**
     * Handle the Candidate "created" event.
     */
    public function created(Candidate $candidate): void
    {
        $this->sync($candidate);
    }

    /**
     * Handle the Candidate "updated" event.
     */
    public function updated(Candidate $candidate): void
    {
        $this->sync($candidate);
    }

    /**
     * Handle the Candidate "deleted" event.
     */
    public function deleted(Candidate $candidate): void
    {
        $this->guard(function () use ($candidate): void {
            $this->indexer->deleteOne((string) $candidate->id);
        }, 'delete', (string) $candidate->id);
    }

    /**
     * Index a single candidate, ignoring search-backend failures.
     */
    private function sync(Candidate $candidate): void
    {
        $this->guard(function () use ($candidate): void {
            $this->indexer->indexOne($candidate);
        }, 'index', (string) $candidate->id);
    }

    /**
     * Run a write operation when syncing is enabled.
     *
     * @param callable(): void $operation
     * @param string $action
     * @param string $candidateId
     */
    private function guard(callable $operation, string $action, string $candidateId): void
    {
        if (!config('elasticsearch.sync_enabled', true)) {
            return;
        }

        // When Elasticsearch is down, don't pay connection timeouts on every
        // candidate write. The ping result is cached briefly so a recovered
        // cluster is picked up automatically.
        $reachable = Cache::remember('search:es_reachable', 30, fn (): bool => $this->indexer->isAvailable());

        if (!$reachable) {
            return;
        }

        try {
            $operation();
        } catch (Throwable $e) {
            Cache::forget('search:es_reachable');

            Log::debug(sprintf(
                'Elasticsearch sync skipped (candidate %s %s failed): %s',
                $candidateId,
                $action,
                $e->getMessage()
            ));
        }
    }
}