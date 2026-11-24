<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Chat Collections
|--------------------------------------------------------------------------
|
| Every collection is a searchable corpus. The registry drives both the
| keyword retriever (which columns to scan) and the vector indexer (which
| rows to chunk and embed).
|
| source_type = "table" → read rows from `source_table`
| source_type = "files" → read .md/.txt files from `source_dir`
|
| Adding a new domain (organizational docs, HR policies, engineering
| standards) is a config change, not a code change.
|
*/

return [

    /*
    |----------------------------------------------------------------------
    | Talent domain
    |----------------------------------------------------------------------
    */

    'jobvision-chat' => [
        'label' => 'Job Postings',
        'description' => 'Job posts crawled from the JobVision employer API.',
        'source_type' => 'table',
        'source_table' => 'job_posts',
        'text_columns' => ['title', 'description', 'skills'],
        'display_columns' => [
            'title', 'description', 'skills', 'experience_years',
            'location', 'employment_type',
        ],
        'label_column' => 'title',
        'doc_type' => 'job_post',
        'enabled' => true,
    ],

    'candidates' => [
        'label' => 'Candidates',
        'description' => 'Applicants collected from JobVision job posts.',
        'source_type' => 'table',
        'source_table' => 'candidates',
        'text_columns' => ['full_name', 'skills', 'raw_profile'],
        'display_columns' => [
            'full_name', 'skills', 'experience_years',
            'location', 'employment_type',
        ],
        'label_column' => 'full_name',
        'doc_type' => 'candidate',
        'enabled' => true,
    ],

    /*
    |----------------------------------------------------------------------
    | Organization domain (multi-topic documentation)
    |----------------------------------------------------------------------
    |
    | Point `source_dir` at a directory of Markdown/text files. Drop a file
    | in, re-run `php artisan chat:index`, and it becomes searchable.
    |
    */

    'org-docs' => [
        'label' => 'Organization Docs',
        'description' => 'Internal organizational documentation.',
        'source_type' => 'files',
        'source_dir' => 'docs/organization',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

    'hr-policies' => [
        'label' => 'HR Policies',
        'description' => 'Human-resources policy documents.',
        'source_type' => 'files',
        'source_dir' => 'docs/hr',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

    'engineering-standards' => [
        'label' => 'Engineering Standards',
        'description' => 'Engineering specifications, standards and checklists.',
        'source_type' => 'files',
        'source_dir' => 'docs/engineering',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

];
