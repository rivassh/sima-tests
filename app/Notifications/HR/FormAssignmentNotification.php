<?php

namespace App\Notifications\HR;

use App\Modules\HR\Models\FormAssignment;
use App\Notifications\BaseNotification;
use Illuminate\Notifications\Messages\MailMessage;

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
        return ['mail', 'database'];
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

    public function toMail(mixed $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.url'), '/').'/hr/my-forms/'.$this->assignment->id;
        $dueDate = optional($this->assignment->due_date)->toDateString();
        $webEntryUrl = null;

        if ($this->assignment->type === 'processmaker' && $this->assignment->pm4_request_id) {
            $webEntryPattern = config('processmaker.web_entry_url', '{base_url}/requests/{requestId}');
            $baseUrl = rtrim((string) config('processmaker.base_url', ''), '/');
            $webEntryUrl = str_replace(
                ['{base_url}', '{requestId}'],
                [$baseUrl, $this->assignment->pm4_request_id],
                $webEntryPattern
            );
        }

        $message = (new MailMessage)
            ->subject('فرم جدید: '.$this->assignment->title)
            ->greeting('با سلام '.($notifiable->name ?? 'همکار گرامی').'،')
            ->line('یک فرم برای شما در سامانه سیما ثبت شده است که تکمیل آن الزامی است.')
            ->line('عنوان فرم: '.$this->assignment->title);

        if ($this->assignment->description) {
            $message->line('توضیحات: '.$this->assignment->description);
        }

        if ($dueDate) {
            $message->line('موعد تحویل: '.$dueDate);
        }

        if ($webEntryUrl) {
            $message->line('لینک відкриه در فرآیندмеکر: '.$webEntryUrl);
            $message->action('باز کردن در فرآیندмеکر', $webEntryUrl);
        }

        return $message
            ->action('تکمیل فرم', $url)
            ->line('در صورت مشاهده این پیام، لطفاً از طریق لینک بالا فرم را تکمیل کنید.')
            ->salutation('مدیریت منابع انسانی');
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
