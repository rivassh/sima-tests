<?php

namespace App\Notifications;

use App\Services\Communication\PreventsDuplicateEmails;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Base notification class with built-in duplicate prevention.
 * 
 * Extend this class instead of Laravel's Notification to automatically
 * prevent sending similar emails.
 */
abstract class BaseNotification extends Notification
{
    use Queueable, PreventsDuplicateEmails;

    /** @var float Default similarity threshold */
    protected float $similarityThreshold = 0.85;

    /** @var string|null Cache key prefix */
    protected ?string $similarityKeyPrefix = null;

    /**
     * Determine if the notification should be sent.
     * Checks for similar previously sent emails.
     */
    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        // Only check for mail channel
        if ($channel !== 'mail') {
            return true;
        }

        return $this->shouldSendNotification($notifiable);
    }

    /**
     * Called after notification is sent successfully.
     * Stores fingerprint for future duplicate detection.
     */
    public function sent(mixed $notifiable, string $channel, mixed $response = null): void
    {
        if ($channel === 'mail') {
            $this->storeNotificationFingerprint($notifiable);
        }
    }

    /**
     * Get email content for similarity checking.
     * Override to customize what content is compared.
     */
    protected function getEmailContentForSimilarityCheck(mixed $notifiable): string
    {
        if (method_exists($this, 'toMail')) {
            $message = $this->toMail($notifiable);
            if ($message instanceof \Illuminate\Notifications\Messages\MailMessage) {
                return $this->extractMailContent($message);
            }
        }

        // Fallback: use toArray data
        $data = $this->toArray($notifiable);
        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}