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
];
