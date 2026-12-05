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
    | HR domain (synced into local HR tables)
    |----------------------------------------------------------------------
    |
    | Departments and employees are managed in the HR module and become
    | searchable by the assistant through these table collections. Only
    | non-sensitive columns are exposed.
    |
    */

    'hr-departments' => [
        'label' => 'HR Departments',
        'description' => 'Organizational departments and their headcount.',
        'source_type' => 'table',
        'source_table' => 'departments',
        'text_columns' => ['name', 'description', 'type', 'location'],
        'display_columns' => ['name', 'description', 'type', 'location', 'headcount'],
        'label_column' => 'name',
        'doc_type' => 'department',
        'enabled' => true,
    ],

    'hr-employees' => [
        'label' => 'Employees',
        'description' => 'Employees synced into the HR module (non-sensitive fields only).',
        'source_type' => 'table',
        'source_table' => 'users',
        'text_columns' => ['name', 'employment_type', 'status'],
        'display_columns' => ['name', 'employment_type', 'status', 'department_id'],
        'label_column' => 'name',
        'doc_type' => 'employee',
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

    'test' => [
        'label' => 'Test Collection',
        'description' => 'A test collection for verifying chat collection setup.',
        'source_type' => 'files',
        'source_dir' => 'docs/test',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

    'health' => [
        'label' => 'سلامت',
        'description' => 'مجموعه مطالب مرتبط با سلامت و درمان',
        'source_type' => 'files',
        'source_dir' => 'docs/health',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],
    'security' => [
        'label' => 'Security',
        'description' => 'Security collection',
        'source_type' => 'files',
        'source_table' => null,
        'source_dir' => 'docs/security',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

    'company-profile' => [
        'label' => 'Company Profile',
        'description' => 'پروفایل و اطلاعات پایه شرکت.',
        'source_type' => 'files',
        'source_dir' => 'docs/company-profile',
        'text_columns' => ['content'],
        'display_columns' => ['content'],
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],
    'test-engineering-docs' => [
        'label' => 'Engineering Docs',
        'description' => 'Engineering documentation',
        'source_type' => 'table',
        'source_table' => 'users',
        'source_dir' => NULL,
        'text_columns' => array (
  0 => 'name',
  1 => 'email',
),
        'display_columns' => array (
  0 => 'name',
  1 => 'email',
),
        'label_column' => 'name',
        'doc_type' => 'document',
        'enabled' => true,
    ],
    'test-my-docs' => [
        'label' => 'My Docs',
        'description' => NULL,
        'source_type' => 'table',
        'source_table' => 'users',
        'source_dir' => NULL,
        'text_columns' => array (
  0 => 'name',
),
        'display_columns' => array (
),
        'label_column' => 'id',
        'doc_type' => 'document',
        'enabled' => true,
    ],
    'test-revisit' => [
        'label' => 'Revisited Collection',
        'description' => NULL,
        'source_type' => 'table',
        'source_table' => 'users',
        'source_dir' => NULL,
        'text_columns' => array (
  0 => 'name',
),
        'display_columns' => array (
),
        'label_column' => 'name',
        'doc_type' => 'document',
        'enabled' => true,
    ],
    'test-file-docs' => [
        'label' => 'File Docs',
        'description' => 'Docs loaded from files',
        'source_type' => 'files',
        'source_table' => NULL,
        'source_dir' => 'docs/test-file-docs',
        'text_columns' => array (
  0 => 'content',
),
        'display_columns' => array (
),
        'label_column' => 'title',
        'doc_type' => 'document',
        'enabled' => true,
    ],

];