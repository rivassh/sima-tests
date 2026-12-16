<?php

namespace App\Notifications\HR;

use App\Modules\HR\Models\FormSubmission;
use App\Notifications\BaseNotification;

class FormReviewResultNotification extends BaseNotification
{
    protected float $similarityThreshold = 0.95;

    public function __construct(
        protected FormSubmission $submission
    ) {
        $this->similarityKeyPrefix = 'form:review:';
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
            'form_review_result',
            $this->submission->id,
            $this->submission->status,
            (string) $this->submission->reviewed_at,
            (string) $notifiable->getKey(),
        ]);
    }

    public function toArray(mixed $notifiable): array
    {
        $assignment = $this->submission->assignment;

        return [
            'type' => 'form_review_result',
            'form_assignment_id' => $assignment?->id,
            'form_submission_id' => $this->submission->id,
            'title' => $assignment?->title,
            'status' => $this->submission->status,
            'reviewed_at' => optional($this->submission->reviewed_at)->toISOString(),
            'action_url' => $assignment ? '/hr/my-forms/'.$assignment->id : null,
            'priority' => $this->submission->status === FormSubmission::STATUS_REJECTED ? 'high' : 'low',
        ];
    }
}
