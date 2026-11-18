<?php

namespace App\Services\Communication;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Trait to add email similarity prevention to Notifications.
 *
 * Usage:
 *     class HRNotification extends Notification
 *     {
 *         use PreventsDuplicateEmails;
 *         
 *         protected float $similarityThreshold = 0.85;
 *     }
 */
trait PreventsDuplicateEmails
{
    /** @var float Similarity threshold (0.0-1.0) */
    protected float $similarityThreshold = 0.85;

    /** @var string|null Cache key prefix for this notification type */
    protected ?string $similarityKeyPrefix = null;

    /**
     * Get the email content for similarity checking.
     * Override in your Notification class.
     */
    protected function getEmailContentForSimilarityCheck(mixed $notifiable): string
    {
        // Default: use the mail message content
        $message = $this->toMail($notifiable);
        return $this->extractMailContent($message);
    }

    /**
     * Extract text content from MailMessage.
     */
    protected function extractMailContent(MailMessage $message): string
    {
        $parts = [];
        
        if ($message->subject) {
            $parts[] = $message->subject;
        }
        
        if ($message->greeting) {
            $parts[] = $message->greeting;
        }
        
        if ($message->salutation) {
            $parts[] = $message->salutation;
        }
        
        foreach ($message->introLines as $line) {
            $parts[] = $line;
        }
        
        foreach ($message->outroLines as $line) {
            $parts[] = $line;
        }
        
        if ($message->actionText && $message->actionUrl) {
            $parts[] = $message->actionText . ' ' . $message->actionUrl;
        }
        
        return implode("\n", $parts);
    }

    /**
     * Check if this notification should be sent (not a duplicate).
     */
    protected function shouldSendNotification(mixed $notifiable): bool
    {
        $service = app(EmailSimilarityService::class);
        $content = $this->getEmailContentForSimilarityCheck($notifiable);
        $keyPrefix = $this->similarityKeyPrefix ?? 'email:similarity:notification:' . static::class . ':';
        
        $result = $service->checkSimilarity($content, [
            'threshold' => $this->similarityThreshold,
            'keyPrefix' => $keyPrefix,
        ]);
        
        // Log if similar email detected
        if ($result['is_similar']) {
            \Log::warning('Duplicate email prevented', [
                'notification' => static::class,
                'notifiable_id' => $notifiable->getKey(),
                'similarity' => $result['similarity'],
                'matched_fingerprint' => $result['matched_fingerprint'],
            ]);
            
            return false;
        }
        
        return true;
    }

    /**
     * Store fingerprint after successful send.
     */
    protected function storeNotificationFingerprint(mixed $notifiable): void
    {
        $service = app(EmailSimilarityService::class);
        $content = $this->getEmailContentForSimilarityCheck($notifiable);
        $keyPrefix = $this->similarityKeyPrefix ?? 'email:similarity:notification:' . static::class . ':';
        
        $service->storeFingerprint($content, [
            'notification_class' => static::class,
            'notifiable_type' => get_class($notifiable),
            'notifiable_id' => $notifiable->getKey(),
            'sent_at' => now()->toISOString(),
        ]);
    }
}