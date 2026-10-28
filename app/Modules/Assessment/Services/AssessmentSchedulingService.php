<?php

namespace App\Modules\Assessment\Services;

use App\Models\CandidateAssessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\ShortlistItem;
use Illuminate\Support\Collection;

class AssessmentSchedulingService
{
    public function scheduleAssessmentForShortlisted(
        string $shortlistId,
        string $shortlistItemId,
        string $templateType = null,
        array $options = []
    ): CandidateAssessment
    {
        $shortlist = Shortlist::findOrFail($shortlistId);
        $shortlistItem = ShortlistItem::findOrFail($shortlistItemId);

        $candidate = $shortlistItem->candidate();
        if (!$candidate) {
            throw new \Exception('Candidate not found for shortlisted item');
        }

        $template = $this->selectTemplateForScheduling($templateType, $shortlist, $candidate);

        $assessment = CandidateAssessment::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'candidate_id' => $candidate->id,
            'job_title' => $shortlist->job_title ?? $shortlist->title ?? 'Unknown',
            'shortlist_id' => $shortlistId,
            'shortlist_item_id' => $shortlistItemId,
            'assessment_template_id' => $template->id ?? null,
            'status' => 'scheduled',
            'technical_score' => null,
            'cultural_score' => null,
            'overall_score' => null,
            'reasoning' => [],
            'shortlisted' => true,
            'timestamp' => now(),
        ]);

        return $assessment;
    }

    public function scheduleForMultipleShortlisted(
        string $shortlistId,
        array $candidateIds = null,
        array $options = []
    ): Collection
    {
        $shortlist = Shortlist::findOrFail($shortlistId);

        $query = $shortlist->items()
            ->whereHas('candidate');

        if ($candidateIds) {
            $query->whereIn('candidate_id', $candidateIds);
        }

        $shortlistItems = $query->get();
        $assessments = collect();

        foreach ($shortlistItems as $shortlistItem) {
            try {
                $assessment = $this->scheduleAssessmentForShortlisted(
                    $shortlistId,
                    $shortlistItem->id,
                    $options['template_type'] ?? null,
                    $options
                );
                $assessments->push($assessment);
            } catch (\Exception $e) {
                continue;
            }
        }

        return $assessments;
    }

    public function rejectInvalidType(string $shortlistItemId): bool
    {
        $shortlistItem = ShortlistItem::findOrFail($shortlistItemId);

        $assessment = CandidateAssessment::where('shortlist_item_id', $shortlistItemId)->first();

        if (!$assessment) {
            return false;
        }

        $assessment->update([
            'status' => 'rejected',
            'reasoning' => ['error' => 'Invalid assessment type requested'],
        ]);

        return true;
    }

    protected function selectTemplateForScheduling(
        ?string $templateType,
        Shortlist $shortlist,
        $candidate
    ): ?AssessmentTemplate
    {
        if ($templateType) {
            return AssessmentTemplate::where('type', $templateType)
                ->where('is_active', true)
                ->first();
        }

        return AssessmentTemplate::where('type', 'technical')
            ->where('is_active', true)
            ->first();
    }

    public function getScheduledAssessmentsByShortlist(string $shortlistId): Collection
    {
        return CandidateAssessment::where('shortlist_id', $shortlistId)
            ->where('status', 'scheduled')
            ->get();
    }

    public function updateAssessmentStatus(string $assessmentId, string $status, array $data = []): bool
    {
        $assessment = CandidateAssessment::findOrFail($assessmentId);

        $assessment->update(array_merge(['status' => $status], $data));

        return true;
    }
}