<?php

namespace App\Modules\Assessment\Services;

use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\ShortlistItem;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Models\CandidateAssessment;
use Illuminate\Support\Facades\DB;

class AssessmentScheduler
{
    /** @var array<int, string> Supported assessment types */
    public const SUPPORTED_TYPES = [
        AssessmentTemplate::TYPE_TECHNICAL,
        AssessmentTemplate::TYPE_BEHAVIORAL,
        AssessmentTemplate::TYPE_COGNITIVE,
    ];

    /**
     * Create candidate assessments for every shortlisted item using a template.
     *
     * @param AssessmentTemplate $template
     * @param Shortlist $shortlist
     * @return int Number of assessments created
     */
    public function scheduleForShortlist(AssessmentTemplate $template, Shortlist $shortlist): int
    {
        if (!in_array($template->type, self::SUPPORTED_TYPES, true)) {
            throw new \InvalidArgumentException(
                "Unsupported assessment type '{$template->type}'. " .
                implode(', ', self::SUPPORTED_TYPES)
            );
        }

        $items = $shortlist->items()->orderBy('rank')->get();
        $now = now();
        $created = 0;

        foreach ($items as $item) {
            $candidateAssessment = CandidateAssessment::create([
                'id' => \Illuminate\Support\Str::uuid(),
                'candidate_id' => $item->candidate_id,
                'shortlist_id' => $shortlist->id,
                'shortlist_item_id' => $item->id,
                'template_id' => $template->id,
                'job_title' => null,
                'status' => 'scheduled',
                'scheduled_at' => $now,
                'completed_at' => null,
                'feedback' => null,
                'technical_score' => null,
                'cultural_score' => null,
                'overall_score' => null,
                'reasoning' => [],
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Schedule using a raw list of shortlist item IDs (lightweight entry point).
     *
     * @param AssessmentTemplate $template
     * @param array $shortlistItemIds
     * @param Shortlist $shortlist
     * @return int Number of assessments created
     */
    public function scheduleByIds(AssessmentTemplate $template, Shortlist $shortlist, array $shortlistItemIds): int
    {
        if (!in_array($template->type, self::SUPPORTED_TYPES, true)) {
            throw new \InvalidArgumentException(
                "Unsupported assessment type '{$template->type}'."
            );
        }

        $items = ShortlistItem::whereIn('id', $shortlistItemIds)
            ->where('shortlist_id', $shortlist->id)
            ->get();

        $now = now();
        $count = 0;

        foreach ($items as $item) {
            CandidateAssessment::create([
                'id' => \Illuminate\Support\Str::uuid(),
                'candidate_id' => $item->candidate_id,
                'shortlist_id' => $shortlist->id,
                'shortlist_item_id' => $item->id,
                'template_id' => $template->id,
                'job_title' => null,
                'status' => 'scheduled',
                'scheduled_at' => $now,
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Mark an assessment as completed and calculate the final score.
     *
     * @param string $assessmentId
     * @param float $technicalScore (0-1)
     * @param float $culturalScore (0-1)
     * @return void
     */
    public function complete(string $assessmentId, float $technicalScore, float $culturalScore): void
    {
        DB::transaction(function () use ($assessmentId, $technicalScore, $culturalScore) {
            $technicalScore = max(0.0, min(1.0, $technicalScore));
            $culturalScore = max(0.0, min(1.0, $culturalScore));
            $overall = ($technicalScore + $culturalScore) / 2.0;

            $assessment = CandidateAssessment::find($assessmentId);
            if ($assessment === null) {
                return;
            }

            $assessment->update([
                'technical_score' => $technicalScore,
                'cultural_score' => $culturalScore,
                'overall_score' => round($overall, 3),
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        });
    }
}