<?php

declare(strict_types=1);

use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Modules\ATS\Services\Screening\ScreeningOrchestrator;
use App\Services\Talent\CandidateSourceFactory;
use App\Models\Candidate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtScreeningOrchestratorBddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = $this->app;
        $provider = new \App\Providers\ATS\ATSServiceProvider($app);
        $provider->register();

        $this->artisan('migrate', ['--path' => 'app/Modules/ATS/database/migrations', '--force' => true]);

        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);
    }

    #[Test]
    public function screening_orchestrator_extracts_matrix_from_job_description(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_extract',
            'source' => 'jobvision',
            'title' => 'HPHT Mechanical Engineer',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position requires SolidWorks CAD modeling, HPHT systems experience (500-700 bar), CNC machining, metals and sealing expertise, 4+ years experience. Must have Bachelor\'s in Mechanical Engineering or equivalent. Required skills: SolidWorks, CATIA, HPHT piping, pressure systems, materials science.',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $engine->method('extractMatrixFromText')->willReturn([
            ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
            ['skill' => 'HPHT systems', 'category' => 'technical', 'weight' => 0.9, 'priority' => 'required', 'required' => true],
            ['skill' => 'CNC machining', 'category' => 'technical', 'weight' => 0.8, 'priority' => 'important', 'required' => false],
        ]);

        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $matrix = $orchestrator->extractRequirementsFromJob($jobPost, $jobPost->description);

        $this->assertIsArray($matrix);
        $this->assertCount(3, $matrix);
        $this->assertArrayHasKey('skill', $matrix[0]);
        $this->assertArrayHasKey('category', $matrix[0]);
        $this->assertArrayHasKey('weight', $matrix[0]);
        $this->assertEquals('SolidWorks', $matrix[0]['skill']);
    }

    #[Test]
    public function screening_orchestrator_uses_existing_matrix(): void
    {
        $existingMatrix = [
            ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
            ['skill' => 'HPHT', 'category' => 'technical', 'weight' => 0.9, 'priority' => 'required', 'required' => true],
        ];

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_existing',
            'source' => 'ats',
            'title' => 'Mechanical Engineer',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Job description',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => $existingMatrix,
        ]);

        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $engine->expects($this->never())->method('extractMatrixFromText');

        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $matrix = $orchestrator->extractRequirementsFromJob($jobPost, 'Different description text');

        $this->assertIsArray($matrix);
        $this->assertEquals($existingMatrix, $matrix);
    }

    #[Test]
    public function screening_orchestrator_screen_a_candidate(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_screen',
            'source' => 'ats',
            'title' => 'Mechanical Engineer',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
                ['skill' => 'HPHT', 'category' => 'technical', 'weight' => 0.8, 'priority' => 'required', 'required' => true],
            ],
        ]);

        $candidate = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_screen_001',
            'source' => 'ats',
            'full_name' => 'Ali Engineer',
            'skills' => ['SolidWorks'],
            'experience_years' => 5,
        ]);

        $application = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate->id,
            'source' => 'ats',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['SolidWorks'], 'experience_years' => 5]),
        ]);

        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $engine->method('scoreCandidates')->willReturn([
            [
                'verdicts' => [
                    ['requirement' => 'SolidWorks', 'met' => true, 'evidence' => 'Has SolidWorks'],
                    ['requirement' => 'HPHT', 'met' => false, 'evidence' => 'No HPHT experience'],
                ],
                'technical_score' => 0.625,
                'overall_score' => 0.6,
            ],
        ]);

        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $result = $orchestrator->screenCandidate($application, $jobPost->requirements_matrix);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('verdicts', $result);
        $this->assertEquals(0.625, $result['technical_score']);
        $this->assertCount(2, $result['verdicts']);
    }

    #[Test]
    public function screening_orchestrator_screen_all_applications_for_job_post(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_screen_all',
            'source' => 'jobvision',
            'title' => 'Senior Mechanical Engineer',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
            ],
        ]);

        $candidate1 = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_all_001',
            'source' => 'jobvision',
            'full_name' => 'Engineer A',
            'skills' => ['SolidWorks'],
            'experience_years' => 5,
        ]);

        $candidate2 = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_all_002',
            'source' => 'jobvision',
            'full_name' => 'Engineer B',
            'skills' => ['SolidWorks', 'CATIA'],
            'experience_years' => 7,
        ]);

        $app1 = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate1->id,
            'source' => 'jobvision',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['SolidWorks'], 'experience_years' => 5]),
        ]);

        $app2 = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate2->id,
            'source' => 'jobvision',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['SolidWorks', 'CATIA'], 'experience_years' => 7]),
        ]);

        $callCount = 0;
        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $engine->method('scoreCandidates')->willReturnCallback(function ($matrix, $profiles) use (&$callCount) {
            $callCount++;
            return [
                [
                    'verdicts' => [['requirement' => 'SolidWorks', 'met' => true, 'evidence' => 'Has SolidWorks']],
                    'technical_score' => 0.9,
                    'overall_score' => 0.85,
                ],
            ];
        });

        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $result = $orchestrator->screenJobPost($jobPost);

        $this->assertEquals($jobPost->id, $result['job_post_id']);
        $this->assertEquals(2, $result['applications_screened']);
        $this->assertArrayHasKey('results', $result);
        $this->assertCount(2, $result['results']);
    }

    #[Test]
    public function screening_orchestrator_throws_on_empty_matrix(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_empty_matrix',
            'source' => 'ats',
            'title' => 'Empty Matrix Role',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [],
        ]);

        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No requirements matrix found for job post');

        $orchestrator->screenJobPost($jobPost);
    }

    #[Test]
    public function screening_orchestrator_screened_applications_persist_scores(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_persist',
            'source' => 'ats',
            'title' => 'Mechanical Engineer',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required', 'required' => true],
            ],
        ]);

        $candidate = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_persist',
            'source' => 'ats',
            'full_name' => 'Persist Test Candidate',
            'skills' => ['SolidWorks'],
            'experience_years' => 4,
        ]);

        $application = Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate->id,
            'source' => 'ats',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['SolidWorks'], 'experience_years' => 4]),
            'screening_score' => 0.0,
        ]);

        $engine = $this->createMock(\App\Services\AI\Agents\GenericScreeningEngine::class);
        $engine->method('scoreCandidates')->willReturn([
            [
                'verdicts' => [['requirement' => 'SolidWorks', 'met' => true, 'evidence' => 'Has SolidWorks']],
                'technical_score' => 0.92,
                'overall_score' => 0.9,
            ],
        ]);

        $orchestrator = new ScreeningOrchestrator($engine, $this->app->make(CandidateSourceFactory::class));

        $result = $orchestrator->screenCandidate($application, $jobPost->requirements_matrix);

        $this->assertEquals(0.92, $result['technical_score']);

        $application->refresh();
        $this->assertEquals(0.92, $application->screening_score);
        $this->assertNotNull($application->screened_at);
    }
}
