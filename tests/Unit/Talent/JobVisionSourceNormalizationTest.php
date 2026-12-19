<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Services\Talent\Sources\JobVisionSource;
use PHPUnit\Framework\TestCase;

class JobVisionSourceNormalizationTest extends TestCase
{
    public function test_full_payload_is_normalized_to_candidate_contract(): void
    {
        $source = new JobVisionSource;
        $profile = $source->parse([
            'candidate_id' => 12345,
            'personal_info' => ['full_name' => 'علی رضایی'],
            'skills' => [['name' => 'PHP'], ['skill_name' => 'Laravel'], 'PHP', ['name' => '']],
            'work_history' => [['job_title' => 'Backend Dev', 'employer' => 'ACME', 'start_date' => '2020-01-01', 'duration' => 3]],
            'education_history' => [['degree' => 'BSc', 'school' => 'UT', 'field' => 'CS']],
            'public_profiles' => [['type' => 'linkedin', 'link' => 'https://linkedin.com/in/ali']],
            'resume_text' => 'raw cv text',
        ]);

        $this->assertSame('12345', $profile['external_id']);
        $this->assertSame('علی رضایی', $profile['full_name']);
        $this->assertSame(['PHP', 'Laravel'], $profile['skills']);
        $this->assertSame('Backend Dev', $profile['experience'][0]['title']);
        $this->assertSame(3, $profile['experience'][0]['duration_years']);
        $this->assertSame('UT', $profile['education'][0]['institution']);
        $this->assertSame('https://linkedin.com/in/ali', $profile['public_profiles'][0]['url']);
        $this->assertSame('raw cv text', $profile['raw_text']);
    }

    public function test_full_name_falls_back_to_profile_payload(): void
    {
        $source = new JobVisionSource;
        $profile = $source->parse(['profile' => ['full_name' => 'سارا محمدی']]);
        $this->assertSame('سارا محمدی', $profile['full_name']);
    }

    public function test_empty_payload_yields_safe_defaults(): void
    {
        $source = new JobVisionSource;
        $profile = $source->parse([]);

        $this->assertSame('', $profile['external_id']);
        $this->assertSame([], $profile['skills']);
        $this->assertSame([], $profile['experience']);
        $this->assertSame([], $profile['education']);
    }
}
