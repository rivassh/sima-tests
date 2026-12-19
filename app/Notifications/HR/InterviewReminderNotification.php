<?php

declare(strict_types=1);

namespace App\Notifications\HR;

use App\Models\Interview;
use App\Notifications\BaseNotification;
use App\Services\Talent\Scheduling\InterviewIcsService;
use Illuminate\Notifications\Messages\MailMessage;

class InterviewReminderNotification extends BaseNotification
{
    protected float $similarityThreshold = 0.95;

    /**
     * Channels with a delivery implementation in this codebase.
     * SMS is configured upstream in MobileAuth as a placeholder only,
     * so an 'sms' entry is filtered out rather than crashing via().
     */
    private const SUPPORTED_CHANNELS = ['mail', 'database'];

    public function __construct(
        protected Interview $interview,
        protected int $offsetMinutes = 60
    ) {
        $this->similarityKeyPrefix = 'interview:reminder:'.$offsetMinutes.':';
    }

    public function via(mixed $notifiable): array
    {
        $raw = config('hr.interview_reminders.channels', ['mail', 'database']);
        $channels = is_string($raw) ? explode(',', $raw) : (array) $raw;
        $channels = array_values(array_filter(array_map(
            fn ($channel) => in_array(trim((string) $channel), self::SUPPORTED_CHANNELS, true) ? trim((string) $channel) : null,
            $channels
        )));

        return $channels !== [] ? $channels : self::SUPPORTED_CHANNELS;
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
            'interview_reminder',
            (string) $this->interview->id,
            (string) $this->offsetMinutes,
            (string) $this->interview->scheduled_at?->toIso8601String(),
            (string) $notifiable->getKey(),
        ]);
    }

    public static function humanizeOffset(int $offsetMinutes): string
    {
        return match (true) {
            $offsetMinutes >= 1440 && $offsetMinutes % 1440 === 0 => ($offsetMinutes / 1440).($offsetMinutes === 1440 ? ' day' : ' days'),
            $offsetMinutes >= 60 && $offsetMinutes % 60 === 0 => ($offsetMinutes / 60).($offsetMinutes === 60 ? ' hour' : ' hours'),
            default => $offsetMinutes.($offsetMinutes === 1 ? ' minute' : ' minutes'),
        };
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $tz = $this->interview->timezone ?: config('app.timezone', 'UTC');
        $when = $this->interview->scheduled_at?->copy()->setTimezone($tz);
        $recipientName = $notifiable->full_name ?? $notifiable->name ?? null;
        $message = (new MailMessage)
            ->subject('یادآوری مصاحبه: '.$this->interview->title)
            ->greeting('با سلام'.($recipientName ? ' '.$recipientName : '').'،')
            ->line('این یک یادآوری برای مصاحبه «'.$this->interview->title.'» است که تا '.self::humanizeOffset($this->offsetMinutes).' دیگر برگزار می‌شود.');

        if ($when) {
            $message->line('زمان برگزاری: '.$when->format('Y-m-d H:i').' ('.$tz.')');
        }

        if ($this->interview->duration_minutes) {
            $message->line('مدت: '.$this->interview->duration_minutes.' دقیقه');
        }

        if ($this->interview->location) {
            $message->line('مکان: '.$this->interview->location);
        }

        if ($this->interview->video_link) {
            $message->line('لینک ویدئو: '.$this->interview->video_link);
            $message->action('ورود به مصاحبه', $this->interview->video_link);
        }

        if ($this->interview->interviewer) {
            $message->line('مصاحبه‌کننده: '.$this->interview->interviewer->name);
        }

        try {
            $icsService = app(InterviewIcsService::class);
            $message->attachData($icsService->generate($this->interview), $icsService->filename($this->interview), [
                'mime' => 'text/calendar',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('InterviewReminderNotification: ICS attach failed', [
                'interview_id' => $this->interview->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $message
            ->line('دعوت‌نامه تقویمی (ICS) به این پیام پیوست شده است.')
            ->salutation('مدیریت منابع انسانی');
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'type' => 'interview_reminder',
            'interview_id' => $this->interview->id,
            'offset_minutes' => $this->offsetMinutes,
            'title' => $this->interview->title,
            'scheduled_at' => $this->interview->scheduled_at?->toIso8601String(),
            'timezone' => $this->interview->timezone,
            'location' => $this->interview->location,
            'video_link' => $this->interview->video_link,
            'action_url' => '/hr/interviews/'.$this->interview->id,
            'priority' => 'medium',
        ];
    }
}
