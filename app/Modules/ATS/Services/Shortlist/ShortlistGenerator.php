<?php

namespace App\Modules\ATS\Services\Shortlist;

use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\ShortlistItem;
use App\Modules\ATS\Models\Application;
use App\Services\AI\Agents\GenericScreeningEngine;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class ShortlistGenerator
{
    public function __construct(
        protected GenericScreeningEngine $engine,
    ) {
    }

    public function generate(JobPost $jobPost, int $limit = 5, ?array $candidateIds = null): Shortlist
    {
        $matrix = $jobPost->requirements_matrix ?? [];

        if (empty($matrix)) {
            $matrix = $this->engine->extractMatrixFromText($jobPost->description ?? '');
            $jobPost->update(['requirements_matrix' => $matrix]);
        }

        // If candidateIds provided directly, use them; otherwise filter through Applications
        if (!is_null($candidateIds)) {
            $directCandidateIds = $candidateIds;
            $applications = collect();
        } else {
            $applications = Application::where('job_post_id', $jobPost->id)
                ->whereIn('status', [Application::STATUS_APPLIED, Application::STATUS_REVIEWED])
                ->with('candidate')
                ->get();
            $directCandidateIds = $applications->pluck('candidate_id')->toArray();
        }

        if (empty($directCandidateIds)) {
            return Shortlist::create([
                'id' => Str::uuid()->toString(),
                'job_post_id' => $jobPost->id,
                'name' => sprintf('%s - Executive Shortlist', $jobPost->title),
                'rationale' => 'No candidates available for screening',
                'candidates' => [],
                'limit' => $limit,
                'status' => 'empty',
                'generated_at' => now(),
            ]);
        }

        $shortlistData = $this->engine->generateShortlist([
            'requirements_matrix' => $matrix,
            'candidate_ids' => $directCandidateIds,
            'limit' => $limit,
            'job_title' => $jobPost->title,
        ]);

        return DB::transaction(function () use ($jobPost, $shortlistData, $limit, $directCandidateIds, $applications) {
            $shortlist = Shortlist::create([
                'id' => Str::uuid()->toString(),
                'job_post_id' => $jobPost->id,
                'name' => sprintf('%s - Executive Shortlist', $jobPost->title),
                'rationale' => sprintf('Top %d candidates ranked by technical fit score', min($limit, count($shortlistData))),
                'candidates' => array_column($shortlistData, 'candidate_id'),
                'limit' => $limit,
                'status' => 'generated',
                'generated_at' => now(),
            ]);

            foreach ($shortlistData as $idx => $item) {
                $candidateId = $item['candidate_id'] ?? $item['uuid'] ?? '';

                ShortlistItem::create([
                    'id' => Str::uuid()->toString(),
                    'shortlist_id' => $shortlist->id,
                    'candidate_id' => $this->resolveCandidateId($candidateId, $directCandidateIds, $applications),
                    'rank' => $item['rank'] ?? ($idx + 1),
                    'overall_score' => $item['overall_score'] ?? $item['technical_score'] ?? 0.0,
                    'rationale' => $item['rationale'] ?? '',
                    'verdicts' => $item['verdicts'] ?? null,
                ]);
            }

            return $shortlist;
        });
    }

    protected function resolveCandidateId(string $id, array $candidateIds, $applications): string
    {
        foreach ($candidateIds as $cid) {
            if ($cid === $id) {
                return $cid;
            }
        }

        $app = $applications->firstWhere('candidate_id', $id);
        return $app ? $app->candidate_id : $id;
    }
}
