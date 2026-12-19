<?php

return [
    /*
    |--------------------------------------------------------------------------
    | HR Kanban temporary auth bypass (dev/debug only)
    |--------------------------------------------------------------------------
    |
    | When enabled, /hr/kanban* and /hr/candidates* web views and the HR API
    | routes needed for kanban inspection (/api/v1/hr/jobs, /api/v1/hr/candidates*)
    | are accessible without OTP/admin authentication. Use only for temporary
    | debugging (e.g. dev2) and keep disabled in all other environments.
    |
    */
    'kanban_auth_bypass' => (bool) env('HR_KANBAN_AUTH_BYPASS', false),

    /*
    |--------------------------------------------------------------------------
    | Interview reminders (task-wbs-031)
    |--------------------------------------------------------------------------
    |
    | The scheduler runs `hr:send-interview-reminders` every 5 minutes; each
    | run queues one SendInterviewReminder job per due (interview, offset)
    | pair (3 tries with backoff = retry on delivery error). A reminder row
    | is written only after successful delivery, so missed ticks are caught
    | up and reminders are never duplicated.
    |
    | offsets_minutes: minutes before the interview — default 24h, 1h, 15m.
    | channels: mail (with ICS invite attached) + database (in-app).
    | SMS has no provider implementation in this codebase yet (see the
    | MobileAuth placeholder), so 'sms' is filtered out of the channels.
    |
    */
    'interview_reminders' => [
        'enabled' => (bool) env('HR_INTERVIEW_REMINDERS_ENABLED', true),
        'offsets_minutes' => env('HR_INTERVIEW_REMINDER_OFFSETS', '1440,60,15'),
        'channels' => env('HR_INTERVIEW_REMINDER_CHANNELS', 'mail,database'),
    ],
];
