<?php

use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\ShortlistItem;
use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\AI\Agents\GenericScreeningEngine;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtModuleBddTest extends TestCase
{
protected function setUp(): void
    {
        parent::setUp();

        // Register ATS service provider for DI container
        $app = $this->app;
        $provider = new \App\Providers\ATS\ATSServiceProvider($app);
        $provider->register();

        // Run migrations
        $this->artisan('migrate', ['--path' => 'app/Modules/ATS/database/migrations', '--force' => true]);

        // Default HTTP fake for LLM calls (LLM adapter uses http://modular-mimo-adapter:8000)
        Http::fake([
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);
    }

    #[Test]
    public function ats_module_structure_exists(): void
    {
        $this->assertTrue(class_exists(\App\Modules\ATS\Controllers\ATSController::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Models\JobPost::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Models\Application::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Models\Shortlist::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Models\ShortlistItem::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Services\Screening\ScreeningOrchestrator::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Services\Shortlist\ShortlistGenerator::class));
        $this->assertTrue(class_exists(\App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator::class));
    }

    #[Test]
    public function ats_can_create_job_post(): void
    {
        $response = $this->actingAs(\App\Models\User::factory()->create())
            ->postJson('/api/v1/ats/job-posts', [
                'title' => 'Mechanical Engineer - HPHT',
                'description' => 'Position requires SolidWorks, HPHT experience, CNC machining skills',
                'department' => 'Engineering',
                'location' => 'Tehran',
            ]);

        $response->assertCreated();
        $response->assertJson(['success' => true]);

        $response->assertJsonStructure([
            'job_post' => ['id', 'title', 'department', 'location', 'status'],
        ]);
    }

    #[Test]
    public function ats_can_get_job_post(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_001',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position requires SolidWorks, HPHT experience',
            'openings' => 2,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $response = $this->actingAs(\App\Models\User::factory()->create())
            ->getJson("/api/v1/ats/job-posts/{$jobPost->id}");

        $response->assertOk();
        $response->assertJson(['success' => true, 'job_post' => ['title' => 'Mechanical Engineer - HPHT']]);
    }

    #[Test]
    public function ats_job_post_not_found_returns_404(): void
    {
        $response = $this->actingAs(\App\Models\User::factory()->create())
            ->getJson('/api/v1/ats/job-posts/00000000-0000-0000-0000-000000000000');

        $response->assertNotFound();
        $response->assertJson(['success' => false, 'error' => 'Not found']);
    }

#[Test]
    public function ats_can_screen_candidates_for_job_post(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_001',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position requires SolidWorks, HPHT experience, CNC machining skills',
            'openings' => 2,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'raw_requirements' => 'Requires SolidWorks, 5+ years experience in HPHT systems, CNC machining proficiency',
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
                ['skill' => 'HPHT systems', 'category' => 'technical', 'weight' => 0.8, 'priority' => 'required', 'required' => true],
                ['skill' => 'CNC machining', 'category' => 'technical', 'weight' => 0.6, 'priority' => 'important', 'required' => true],
                ['skill' => 'experience_5years', 'category' => 'experience', 'weight' => 1.0, 'priority' => 'required', 'required' => true, 'min_experience' => 5],
            ],
        ]);

        $candidate1 = \App\Models\Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_001',
            'source' => 'ats',
            'full_name' => 'John Mechanical',
            'skills' => ['SolidWorks', 'CNC machining', 'HPHT systems'],
            'experience_years' => 7,
            'raw_profile' => json_encode(['skills' => ['SolidWorks', 'CNC machining', 'HPHT systems'], 'experience_years' => 7]),
        ]);

        $candidate2 = \App\Models\Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_002',
            'source' => 'ats',
            'full_name' => 'Jane HVAC',
            'skills' => ['Python', 'Thermodynamics'],
            'experience_years' => 3,
            'raw_profile' => json_encode(['skills' => ['Python', 'Thermodynamics'], 'experience_years' => 3]),
        ]);

        $application1 = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate1->id,
            'source' => 'ats',
            'status' => 'applied',
            'parsed_profile' => json_encode(['skills' => ['SolidWorks', 'CNC machining', 'HPHT systems'], 'experience_years' => 7]),
        ]);

        $application2 = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate2->id,
            'source' => 'ats',
            'status' => 'applied',
            'parsed_profile' => json_encode(['skills' => ['Python', 'Thermodynamics'], 'experience_years' => 3]),
        ]);

        $orchestrator = app(\App\Modules\ATS\Services\Screening\ScreeningOrchestrator::class);

        $result = $orchestrator->screenJobPost($jobPost);

        $this->assertArrayHasKey($application1->id, $result['results']);
        $this->assertArrayHasKey($application2->id, $result['results']);
        $this->assertEquals(2, $result['applications_screened']);

        $this->assertGreaterThan(0, $result['results'][$application1->id]['screening_score']);
        $this->assertEquals('applied', $application1->fresh()->status);
        $this->assertNotNull($application1->fresh()->screened_at);
    }

    #[Test]
    public function ats_crawler_orchestrator_imports_candidates(): void
    {
        // Override Http::fake to handle both JobVision API and LLM calls
        Http::fake([
            'jobvision.ir/*' => Http::response([
                'candidates' => [
                    [
                        'candidate_id' => 'jvid_001',
                        'personal_info' => ['full_name' => 'Ali Engineer'],
                        'skills' => [['name' => 'SolidWorks'], ['name' => 'HPHT systems']],
                        'work_history' => [
                            ['duration_years' => 5, 'title' => 'Mechanical Engineer'],
                        ],
                        'education_history' => [
                            ['degree' => 'B.Sc', 'field_of_study' => 'Mechanical Engineering'],
                        ],
                    ],
                    [
                        'candidate_id' => 'jvid_002',
                        'personal_info' => ['full_name' => 'Sara Designer'],
                        'skills' => [['name' => 'CATIA'], ['name' => 'CAD']],
                        'work_history' => [],
                    ],
                ],
            ], 200),
            '*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_test',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position for HPHT Mechanical Engineer',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $orchestrator = app(\App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator::class);

        $result = $orchestrator->importCandidates($jobPost, 'jobvision');

        $this->assertCount(2, $result);
        $this->assertLessThanOrEqual(2, \App\Models\Candidate::where('source', 'jobvision')->count());
    }
}
