<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shared widget manifest (task-wbs-041)
    |--------------------------------------------------------------------------
    | Single registry of generative-UI widgets rendered via
    | render_dynamic_ui + CanonicalUiSchema (task-wbs-040). Each entry:
    | name (unique), type (CanonicalUiSchema::TYPES), tool that produces it,
    | required_props (canonical props keys), data_keys (expected data keys).
    */

    'widgets' => [
        [
            'name' => 'candidate_table',
            'type' => 'table',
            'tool' => 'render_dynamic_ui',
            'required_props' => ['component', 'title'],
            'data_keys' => ['candidate_id'],
        ],
        [
            'name' => 'candidate_card',
            'type' => 'card',
            'tool' => 'render_dynamic_ui',
            'required_props' => ['component', 'title'],
            'data_keys' => ['candidate_id', 'candidate_name'],
        ],
        [
            'name' => 'job_card',
            'type' => 'card',
            'tool' => 'render_dynamic_ui',
            'required_props' => ['component', 'title'],
            'data_keys' => ['job_id'],
        ],
        [
            'name' => 'screening_result',
            'type' => 'card',
            'tool' => 'screen_candidate',
            'required_props' => ['component', 'title'],
            'data_keys' => ['overall_score', 'shortlisted'],
        ],
        [
            'name' => 'interview_confirmation',
            'type' => 'card',
            'tool' => 'schedule_interview',
            'required_props' => ['component', 'title'],
            'data_keys' => ['starts_at', 'ends_at', 'mode'],
        ],
        [
            'name' => 'metrics_chart',
            'type' => 'chart',
            'tool' => 'render_dynamic_ui',
            'required_props' => ['component', 'title'],
            'data_keys' => ['series'],
        ],
        [
            'name' => 'requirements_form',
            'type' => 'form',
            'tool' => 'render_dynamic_ui',
            'required_props' => ['component', 'title', 'fields'],
            'data_keys' => [],
        ],
    ],

];
