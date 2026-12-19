<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Data retention & disposal (task-wbs-054)
    |--------------------------------------------------------------------------
    | Periods in days. `null` means retain until explicit deletion request.
    | Disposal is executed by `php artisan candidates:purge-expired`
    | (dry-run unless --execute is passed).
    */

    'candidates' => [
        // Archived/rejected candidate rows are hard-deleted after this period.
        'archived_days' => env('RETENTION_CANDIDATES_ARCHIVED_DAYS', 365),
        // Raw external payloads embedded in raw_profile are stripped after this period.
        'raw_profile_days' => env('RETENTION_RAW_PROFILE_DAYS', 180),
    ],

    'screening_results' => [
        'days' => env('RETENTION_SCREENING_DAYS', 365),
    ],

    'chat_history' => [
        'days' => env('RETENTION_CHAT_DAYS', 180),
    ],

    'documents' => [
        // HR personnel documents (files on disk) — review before disposal.
        'days' => env('RETENTION_DOCUMENTS_DAYS', null),
    ],

    'consent' => [
        // Candidates fetched from external sources are processed under the
        // legitimate-interest basis documented in
        // docs/privacy-retention-policy.md; opt-out requests delete the row.
        'opt_out_honour_days' => 7,
    ],

];
