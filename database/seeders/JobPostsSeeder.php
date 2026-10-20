<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JobPostsSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('job_posts')->count() > 0) {
            $this->command?->info('job_posts already seeded, skipping.');

            return;
        }

        $now = now();

        $rows = [
            [
                'source' => 'jobvision',
                'title' => 'Senior Backend Developer (Laravel)',
                'company' => 'JobVision',
                'description' => 'We are looking for a senior backend developer to build and maintain large-scale Laravel and PostgreSQL services. You will design REST APIs, work with Redis caching and Docker deployments, and mentor junior engineers.',
                'skills' => json_encode(['PHP', 'Laravel', 'PostgreSQL', 'Redis', 'Docker', 'REST API']),
                'experience_years' => 5,
                'location' => 'Tehran',
                'employment_type' => 'full_time',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(3),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'jobvision',
                'title' => 'Python Django Developer',
                'company' => 'JobVision',
                'description' => 'Join our platform team as a Python Django developer. You will build APIs, write background workers, containerize services with Docker, and work with PostgreSQL databases.',
                'skills' => json_encode(['Python', 'Django', 'PostgreSQL', 'Docker', 'Redis', 'Celery']),
                'experience_years' => 3,
                'location' => 'Tehran',
                'employment_type' => 'full_time',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(7),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'jobvision',
                'title' => 'Front-End Engineer (Vue.js)',
                'company' => 'JobVision',
                'description' => 'We need a front-end engineer skilled in Vue.js and modern CSS to build responsive dashboards for our recruitment platform. Experience with Vite and REST API integration is required.',
                'skills' => json_encode(['JavaScript', 'Vue.js', 'CSS', 'Vite', 'REST API']),
                'experience_years' => 2,
                'location' => 'Remote',
                'employment_type' => 'full_time',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(1),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'jobvision',
                'title' => 'Data Analyst',
                'company' => 'JobVision',
                'description' => 'Analyze recruitment funnel metrics and produce dashboards. You will write SQL queries against PostgreSQL and present insights to hiring managers in Persian and English.',
                'skills' => json_encode(['SQL', 'PostgreSQL', 'Python', 'Power BI', 'Data Analysis']),
                'experience_years' => 3,
                'location' => 'Tehran',
                'employment_type' => 'full_time',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(5),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'jobvision',
                'title' => 'HR Recruitment Specialist',
                'company' => 'JobVision',
                'description' => 'Manage full-cycle recruitment for technical positions: sourcing, screening, interview scheduling and candidate onboarding. Persian communication skills are essential.',
                'skills' => json_encode(['Recruitment', 'Screening', 'Interviewing', 'Onboarding', 'Persian']),
                'experience_years' => 2,
                'location' => 'Tehran',
                'employment_type' => 'full_time',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(2),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'source' => 'jobvision',
                'title' => 'DevOps Engineer',
                'company' => 'JobVision',
                'description' => 'Operate and scale our containerized platform. You will manage Docker and Kubernetes deployments, CI/CD pipelines, and PostgreSQL replication for production workloads.',
                'skills' => json_encode(['Docker', 'Kubernetes', 'CI/CD', 'Linux', 'PostgreSQL']),
                'experience_years' => 4,
                'location' => 'Remote',
                'employment_type' => 'contract',
                'status' => 'active',
                'published_at' => $now->copy()->subDays(10),
                'acl_roles' => json_encode(['admin', 'recruiter']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('job_posts')->insert($rows);

        $this->command?->info('Seeded '.count($rows).' job posts.');
    }
}
