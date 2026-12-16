<?php

namespace App\Notifications;

use App\Models\Interview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InterviewReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        protected Interview $interview,
        protected string $reminderType = 'default'
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $timeUntil = now()->diffForHumans($this->interview->scheduled_at, ['absolute' => true]);
        $typeLabel = $this->getReminderTypeLabel();

        $name = $notifiable->full_name ?? $notifiable->first_name ?? 'Candidate';

        return (new MailMessage)
            ->subject("Interview Reminder: {$this->interview->title}")
            ->greeting("Hello {$name},")
            ->line("This is a {$typeLabel} for your upcoming interview.")
            ->line("**Interview:** {$this->interview->title}")
            ->line("**Scheduled:** {$this->interview->scheduled_at->format('Y-m-d H:i')}")
            ->line("**Duration:** {$this->interview->duration_minutes} minutes")
            ->when($this->interview->meeting_url, function ($mail) {
                $mail->line("**Meeting Link:** {$this->interview->meeting_url}");
            })
            ->when($this->interview->location, function ($mail) {
                $mail->line("**Location:** {$this->interview->location}");
            })
            ->line("**Time until interview:** {$timeUntil}")
            ->action('View Interview Details', url("/candidates/{$this->interview->candidate_id}/interviews/{$this->interview->id}"))
            ->line('Please ensure you are prepared and available at the scheduled time.')
            ->salutation('Best regards, The Recruitment Team');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'interview_id' => $this->interview->id,
            'interview_title' => $this->interview->title,
            'scheduled_at' => $this->interview->scheduled_at->toIso8601String(),
            'reminder_type' => $this->reminderType,
            'time_until_minutes' => now()->diffInMinutes($this->interview->scheduled_at, false),
        ];
    }

    protected function getReminderTypeLabel(): string
    {
        return match ($this->reminderType) {
            '24h' => '24-hour reminder',
            '1h' => '1-hour reminder',
            '15m' => '15-minute reminder',
            default => 'reminder',
        };
    }
}
