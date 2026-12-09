<?php

namespace App\Notifications\HR;

use App\Modules\HR\Models\FormAssignment;
use App\Notifications\BaseNotification;

class FormReminderNotification extends BaseNotification
{
    protected float $similarityThreshold = 0.95;

    public function __construct(
        protected FormAssignment $assignment,
        protected string $reminderType = 'due_soon'
    ) {
        $this->similarityKeyPrefix = 'form:reminder:'.$reminderType.':';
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
            'form_reminder',
            $this->reminderType,
            $this->assignment->id,
            (string) $notifiable->getKey(),
            (string) now()->toDateString(),
        ]);
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'type' => 'form_reminder',
            'reminder_type' => $this->reminderType,
            'form_assignment_id' => $this->assignment->id,
            'title' => $this->assignment->title,
            'due_date' => optional($this->assignment->due_date)->toDateString(),
            'action_url' => '/hr/my-forms/'.$this->assignment->id,
            'priority' => 'medium',
        ];
    }
}
