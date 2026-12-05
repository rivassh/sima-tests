<?php

namespace App\Notifications\HR;

use App\Modules\HR\Models\FormAssignment;
use App\Notifications\BaseNotification;

class FormAssignmentNotification extends BaseNotification
{
    protected float $similarityThreshold = 0.9;

    public function __construct(
        protected FormAssignment $assignment
    ) {
        $this->similarityKeyPrefix = 'form:assignment:';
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
        return implode("\n", array_filter([
            'form_assignment',
            $this->assignment->id,
            $this->assignment->title,
            (string) $this->assignment->due_date,
            (string) $notifiable->getKey(),
        ]));
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'type' => 'form_assignment',
            'form_assignment_id' => $this->assignment->id,
            'title' => $this->assignment->title,
            'due_date' => optional($this->assignment->due_date)->toDateString(),
            'action_url' => '/my-forms/'.$this->assignment->id,
            'priority' => $this->assignment->settings['priority'] ?? 'medium',
        ];
    }
}
