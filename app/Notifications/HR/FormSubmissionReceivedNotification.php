<?php

namespace App\Notifications\HR;

use App\Modules\HR\Models\FormSubmission;
use App\Notifications\BaseNotification;

class FormSubmissionReceivedNotification extends BaseNotification
{
    protected float $similarityThreshold = 0.95;

    public function __construct(
        protected FormSubmission $submission
    ) {
        $this->similarityKeyPrefix = 'form:submission:';
    }

    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        if ($channel === 'database') {
            return $this->shouldSendNotification($notifiable);
        }

        return parent::shouldSend($notifiable, $channel);
    }

    public function sent(mixed $notifiable, string $channel, mixed $response = null): void
    {
        if ($channel === 'database') {
            $this->storeNotificationFingerprint($notifiable);
        }

        parent::sent($notifiable, $channel, $response);
    }

    protected function getEmailContentForSimilarityCheck(mixed $notifiable): string
    {
        return implode("\n", [
            'form_submission_received',
            $this->submission->id,
            (string) $notifiable->getKey(),
        ]);
    }

    public function toArray(mixed $notifiable): array
    {
        $assignment = $this->submission->assignment;

        return [
            'type' => 'form_submission_received',
            'form_assignment_id' => $assignment?->id,
            'form_submission_id' => $this->submission->id,
            'title' => $assignment?->title,
            'submitted_by' => $this->submission->user_id,
            'submitted_at' => optional($this->submission->submitted_at)->toISOString(),
            'action_url' => $assignment ? '/hr/form-assignments/'.$assignment->id.'/submissions' : null,
            'priority' => 'medium',
        ];
    }
}
