<?php

namespace App\Modules\Chat\Tools;

use App\Models\Candidate;
use App\Modules\Chat\Contracts\CanonicalUiSchema;
use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Contracts\ToolInterface;

/**
 * Interview scheduling proposal tool (task-wbs-015 E2E flow:
 * search -> card -> screening -> schedule interview -> confirmation summary).
 *
 * Validates the proposal, verifies the candidate exists, and returns a
 * structured confirmation summary + canonical UI card. No persistence yet
 * (no interviews table); the proposal_id is a correlation id for follow-up.
 */
class ScheduleInterviewTool implements ToolInterface
{
    use ToolTrait;

    public function name(): string
    {
        return 'schedule_interview';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'talent';
    }

    public function definition(): array
    {
        return [
            'description' => 'Propose an interview slot for a screened candidate and return a confirmation summary. candidate_id must be a real UUID from a prior candidates result. proposed_at is an ISO-8601 datetime in the future.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'candidate_id' => ['type' => 'string', 'description' => 'UUID of the candidate (from candidates tool).'],
                    'proposed_at' => ['type' => 'string', 'description' => 'ISO-8601 proposed start datetime.'],
                    'duration_minutes' => ['type' => 'integer', 'description' => 'Interview duration in minutes (15-240, default 60).'],
                    'mode' => ['type' => 'string', 'enum' => ['phone', 'video', 'in_person'], 'description' => 'Interview mode.'],
                    'interviewer_name' => ['type' => 'string', 'description' => 'Optional interviewer display name.'],
                ],
                'required' => ['candidate_id', 'proposed_at'],
            ],
        ];
    }

    public function __invoke(array $arguments): array
    {
        $candidateId = trim((string) ($arguments['candidate_id'] ?? ''));
        if ($candidateId === '') {
            return ['success' => false, 'error' => 'candidate_id is required'];
        }

        $proposedRaw = trim((string) ($arguments['proposed_at'] ?? ''));
        $proposedAt = $proposedRaw !== '' ? date_create_immutable($proposedRaw) : false;
        if ($proposedAt === false) {
            return ['success' => false, 'error' => 'proposed_at must be a valid ISO-8601 datetime'];
        }
        if ($proposedAt <= new \DateTimeImmutable) {
            return ['success' => false, 'error' => 'proposed_at must be in the future'];
        }

        $duration = (int) ($arguments['duration_minutes'] ?? 60);
        if ($duration < 15 || $duration > 240) {
            return ['success' => false, 'error' => 'duration_minutes must be between 15 and 240'];
        }

        $mode = (string) ($arguments['mode'] ?? 'video');
        if (! in_array($mode, ['phone', 'video', 'in_person'], true)) {
            return ['success' => false, 'error' => 'mode must be phone, video or in_person'];
        }

        $candidate = Candidate::find($candidateId);
        if (! $candidate) {
            return ['success' => false, 'error' => "Candidate not found: {$candidateId}"];
        }

        $endsAt = $proposedAt->modify("+{$duration} minutes");
        $summaryText = "مصاحبه با {$candidate->full_name} زمان‌بندی شد.\n\n## جزئیات\n"
            ."شروع: {$proposedAt->format(DATE_ATOM)}\nپایان: {$endsAt->format(DATE_ATOM)}\n"
            ."مدت: {$duration} دقیقه\nشیوه: {$mode}";

        $structured = StructuredResponse::fromFinalAnswer($summaryText);
        $card = CanonicalUiSchema::build([
            'component' => 'card',
            'title' => 'تأیید زمان‌بندی مصاحبه',
            'data' => [
                'candidate_id' => $candidateId,
                'candidate_name' => $candidate->full_name,
                'starts_at' => $proposedAt->format(DATE_ATOM),
                'ends_at' => $endsAt->format(DATE_ATOM),
                'duration_minutes' => $duration,
                'mode' => $mode,
            ],
        ]);

        return [
            'success' => true,
            'status' => 'proposed',
            'proposal_id' => self::newUuid(),
            'candidate_id' => $candidateId,
            'candidate_name' => $candidate->full_name,
            'starts_at' => $proposedAt->format(DATE_ATOM),
            'ends_at' => $endsAt->format(DATE_ATOM),
            'duration_minutes' => $duration,
            'mode' => $mode,
            'summary' => $structured['summary'],
            'sections' => $structured['sections'],
            'card' => $card,
        ];
    }

    private static function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
