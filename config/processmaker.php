<?php

return [

    /*
    |--------------------------------------------------------------------------
    | ProcessMaker V4 integration
    |--------------------------------------------------------------------------
    |
    | SIMA delegates workflow lifecycle (start request, tasks, variables,
    * completion, files) to ProcessMaker V4. Binaries (req2 personnel
    * documents) remain in SIMA; PM4 receives the submitted snapshot +
    * file manifest refs only.
    */

    // No hard-coded default host: a leftover dev IP here made stage silently
    // point at a dead machine while tests stayed green. Set per environment
    // (stage: http://10.1.170.43:<PM_PORT>, compose: http://processmaker-app:80).
    'base_url' => env('PROCESSMAKER_BASE_URL'),
    'token' => env('PROCESSMAKER_TOKEN'),

    'timeout' => env('PROCESSMAKER_TIMEOUT', 15),
    'connect_timeout' => env('PROCESSMAKER_CONNECT_TIMEOUT', 5),

    'retry' => [
        'times' => env('PROCESSMAKER_RETRY_TIMES', 3),
        'sleep' => env('PROCESSMAKER_RETRY_SLEEP', 1000),
    ],

    'process_ids' => [
        'req1' => [
            'process_id' => env('PROCESSMAKER_REQ1_PROCESS_ID'),
            'start_event_node_id' => env('PROCESSMAKER_REQ1_START_EVENT_NODE_ID'),
            'label' => 'درخواست اطلاعات کارمندی HRIS',
        ],
        'req2' => [
            'process_id' => env('PROCESSMAKER_REQ2_PROCESS_ID'),
            'start_event_node_id' => env('PROCESSMAKER_REQ2_START_EVENT_NODE_ID'),
            'label' => 'درخواست تکمیل پرونده پرسنلی',
        ],
    ],

    /**
     * Provisional SIMA user_id => PM4 user_id mapping (JSON object via env).
     * Example: PROCESSMAKER_USER_MAP='{"1": 5, "2": 7}'. Pluggable for a
     * future Keycloak-backed identity map (see Phase 4.4 of the plan).
     */
    'user_map' => (array) (json_decode((string) env('PROCESSMAKER_USER_MAP', '[]'), true) ?: []),

    /**
     * PM4 web entry URL pattern for opening requests directly in PM4 UI.
     * {requestId} placeholder is replaced with the actual request id.
     * Example: 'http://10.1.14.95:83/requests/{requestId}'
     */
    'web_entry_url' => env('PROCESSMAKER_WEB_ENTRY_URL', '{base_url}/requests/{requestId}'),

    'enabled' => env('PROCESSMAKER_ENABLED', false),

];