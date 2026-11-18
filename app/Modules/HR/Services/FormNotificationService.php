<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use App\Models\User;
use App\Notifications\HR\FormAssignmentNotification;
use App\Notifications\HR\FormReminderNotification;
use App\Notifications\HR\FormReviewResultNotification;
use App\Notifications\HR\FormSubmissionReceivedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class FormNotificationService
{
    public function sendAssignment(FormAssignment $assignment, User $user): void
    {
        $user->notify(new FormAssignmentNotification($assignment));
    }

    public function sendReminder(FormAssignment $assignment, User $user, string $reminderType = 'due_soon'): void
    {
        $user->notify(new FormReminderNotification($assignment, $reminderType));
    }

    public function sendSubmissionReceived(FormSubmission $submission, User $reviewer): void
    {
        $reviewer->notify(new FormSubmissionReceivedNotification($submission));
    }

    public function sendReviewResult(FormSubmission $submission): void
    {
        $user = $submission->user;
        if ($user) {
            $user->notify(new FormReviewResultNotification($submission));
        }
    }

    public function sendSubmissionConfirmation(FormSubmission $submission): void
    {
        // Confirmation is same channel/event context as review lifecycle entry for employee
        // Kept as explicit method per plan for extensibility.
        $user = $submission->user;
        if ($user) {
            $user->notify(new FormReviewResultNotification($submission));
        }
    }

    public function markAsRead(User $user, ?string $notificationId = null): int
    {
        $query = $user->unreadNotifications();

        if ($notificationId) {
            $query->where('id', $notificationId);
        }

        return $query->update(['read_at' => now()]);
    }

    public function notifyMany(FormAssignment $assignment, Collection $users): void
    {
        Notification::send($users, new FormAssignmentNotification($assignment));
    }
}
