<?php

declare(strict_types=1);

use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Modules\ATS\Models\Shortlist;
use App\Modules\ATS\Models\ShortlistItem;
use App\Models\Candidate;
use App\Modules\ATS\Services\Shortlist\ShortlistGenerator;
use App\Services\AI\Agents\GenericScreeningEngine;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtShortlistGeneratorBddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = $this->app;
        $provider = new \App\Providers\ATS\ATSServiceProvider($app);
        $provider->register();

        $this->artisan('migrate', ['--path' => 'app/Modules/ATS/database/migrations', '--force' => true]);

        Http::fake([
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'http://localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);
    }

    #[Test]
    public function ats_shortlist_generator_creates_shortlist(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_shortlist',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position for HPHT Mechanical Engineer',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required'],
                ['skill' => 'HPHT systems', 'category' => 'technical', 'weight' => 0.8, 'priority' => 'required'],
            ],
        ]);

        $candidate1 = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_short_001',
            'source' => 'ats',
            'full_name' => 'John Mechanical',
            'skills' => ['SolidWorks', 'HPHT systems'],
            'experience_years' => 7,
        ]);

        $candidate2 = Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_short_002',
            'source' => 'ats',
            'full_name' => 'Jane HVAC',
            'skills' => ['Python', 'Thermodynamics'],
            'experience_years' => 3,
        ]);

        Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate1->id,
            'source' => 'ats',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['SolidWorks', 'HPHT systems'], 'experience_years' => 7]),
            'screening_score' => 0.95,
        ]);

        Application::create([
            'id' => Str::uuid()->toString(),
            'job_post_id' => $jobPost->id,
            'candidate_id' => $candidate2->id,
            'source' => 'ats',
            'status' => Application::STATUS_APPLIED,
            'parsed_profile' => json_encode(['skills' => ['Python', 'Thermodynamics'], 'experience_years' => 3]),
            'screening_score' => 0.30,
        ]);

        $engine = $this->createMock(GenericScreeningEngine::class);

        $engine->method('generateShortlist')->willReturn([
            [
                'candidate_id' => $candidate1->id,
                'uuid' => $candidate1->id,
                'name' => 'John Mechanical',
                'rank' => 1,
                'overall_score' => 0.95,
                'technical_score' => 0.95,
                'rationale' => 'Top candidate: meets SolidWorks and HPHT systems requirements',
                'verdicts' => [
                    ['requirement' => 'SolidWorks', 'met' => true, 'evidence' => 'Candidate has skill: SolidWorks'],
                    ['requirement' => 'HPHT systems', 'met' => true, 'evidence' => 'Candidate has skill: HPHT systems'],
                ],
            ],
            [
                'candidate_id' => $candidate2->id,
                'uuid' => $candidate2->id,
                'name' => 'Jane HVAC',
                'rank' => 2,
                'overall_score' => 0.30,
                'technical_score' => 0.30,
                'rationale' => 'Lower fit: missing required skills',
                'verdicts' => [
                    ['requirement' => 'SolidWorks', 'met' => false, 'evidence' => 'Missing skill: SolidWorks'],
                    ['requirement' => 'HPHT systems', 'met' => false, 'evidence' => 'Missing skill: HPHT systems'],
                ],
            ],
        ]);

        $generator = new ShortlistGenerator($engine);

        $shortlist = $generator->generate($jobPost, 5);

        $this->assertInstanceOf(Shortlist::class, $shortlist);
        $this->assertEquals($jobPost->id, $shortlist->job_post_id);
        $this->assertEquals('generated', $shortlist->status);
        $this->assertCount(2, $shortlist->candidates);
        $this->assertNotNull($shortlist->generated_at);

        $items = ShortlistItem::where('shortlist_id', $shortlist->id)->get();
        $this->assertCount(2, $items);

        $item1 = $items->firstWhere('candidate_id', $candidate1->id);
        $this->assertNotNull($item1);
        $this->assertEquals(1, $item1->rank);
        $this->assertEquals(0.95, $item1->overall_score);
        $this->assertNotNull($item1->verdicts);
    }

    #[Test]
    public function ats_shortlist_generator_empty_when_no_candidates(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_empty',
            'source' => 'ats',
            'title' => 'Empty Role',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $generator = app(ShortlistGenerator::class);

        $shortlist = $generator->generate($jobPost, 5);

        $this->assertInstanceOf(Shortlist::class, $shortlist);
        $this->assertEquals('empty', $shortlist->status);
        $this->assertIsArray($shortlist->candidates);
        $this->assertEmpty($shortlist->candidates);

        $items = ShortlistItem::where('shortlist_id', $shortlist->id)->count();
        $this->assertEquals(0, $items);
    }

    #[Test]
    public function ats_shortlist_generator_custom_limit(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_limit',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position for HPHT Mechanical Engineer',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'requirements_matrix' => [
                ['skill' => 'SolidWorks', 'category' => 'technical', 'weight' => 1.0, 'priority' => 'required'],
                ['skill' => 'HPHT systems', 'category' => 'technical', 'weight' => 0.8, 'priority' => 'required'],
            ],
        ]);

        $candidates = [];
        for ($i = 0; $i < 4; $i++) {
            $candidates[] = Candidate::create([
                'id' => Str::uuid()->toString(),
                'external_id' => 'cand_limit_' . $i,
                'source' => 'ats',
                'full_name' => 'Limit Candidate ' . $i,
                'skills' => ['SolidWorks', 'HPHT systems'],
                'experience_years' => 5,
            ]);
            Application::create([
                'id' => Str::uuid()->toString(),
                'job_post_id' => $jobPost->id,
                'candidate_id' => $candidates[$i]->id,
                'source' => 'ats',
                'status' => Application::STATUS_APPLIED,
                'parsed_profile' => json_encode(['skills' => ['SolidWorks', 'HPHT systems'], 'experience_years' => 5]),
                'screening_score' => 0.95,
            ]);
        }

        $engine = $this->createMock(GenericScreeningEngine::class);
        $engine->method('generateShortlist')->willReturn([
            ['candidate_id' => $candidates[0]->id, 'uuid' => $candidates[0]->id, 'rank' => 1, 'overall_score' => 0.95],
            ['candidate_id' => $candidates[1]->id, 'uuid' => $candidates[1]->id, 'rank' => 2, 'overall_score' => 0.90],
        ]);

        $generator = new ShortlistGenerator($engine);
        $shortlist = $generator->generate($jobPost, 2);

        $this->assertInstanceOf(Shortlist::class, $shortlist);
        $this->assertEquals(2, $shortlist->limit);
        $items = ShortlistItem::where('shortlist_id', $shortlist->id)->get();
        $this->assertCount(2, $items);
    }

    #[Test]
    public function ats_shortlist_generator_empty_matrix_fallback(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_empty_matrix',
            'source' => 'ats',
            'title' => 'Empty Matrix Role',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
            'description' => 'Needs SolidWorks experience with CAD skills',
            'requirements_matrix' => [],
        ]);

        $engine = $this->createMock(GenericScreeningEngine::class);
        $engine->method('extractMatrixFromText')->willReturn([]);
        $engine->method('generateShortlist')->willReturn([]);

        $generator = new ShortlistGenerator($engine);

        $shortlist = $generator->generate($jobPost, 5);

        $this->assertInstanceOf(Shortlist::class, $shortlist);
        $this->assertEquals('empty', $shortlist->status);
        $this->assertEquals([], $shortlist->candidates);
    }
}
