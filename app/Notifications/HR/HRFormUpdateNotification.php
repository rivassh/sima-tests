<?php

namespace App\Notifications\HR;

use App\Notifications\BaseNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * HR Form Update Notification with automatic duplicate prevention.
 */
class HRFormUpdateNotification extends BaseNotification
{
    /** @var float Lower threshold for HR emails (they share templates) */
    protected float $similarityThreshold = 0.7;

    /** @var string Unique prefix for HR notifications */
    protected string $similarityKeyPrefix = 'email:similarity:hr:';

    public function __construct(
        protected string $formTitle,
        protected string $deadline,
        protected array $details = []
    ) {}

    public function via(mixed $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("فرم {$this->formTitle} - به‌روزرسانی الزامی")
            ->greeting("همکاران گرامی،")
            ->line("با سلام و احترام،")
            ->line("با تأکید مدیرعامل محترم و در راستای تکمیل و به‌روزرسانی سیستم اطلاعات منابع انسانی،")
            ->line("لازم است کلیه همکاران نسبت به تکمیل دقیق فرم {$this->formTitle} اقدام نمایند.")
            ->line("موعد تحویل: {$this->deadline}")
            ->line("پیشاپیش از همکاری شما سپاسگزاریم.")
            ->salutation("مدیریت منابع انسانی شرکت مپصا");

        foreach ($this->details as $detail) {
            $message->line($detail);
        }

        return $message;
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'form_title' => $this->formTitle,
            'deadline' => $this->deadline,
            'details' => $this->details,
        ];
    }
}