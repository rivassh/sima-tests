<?php

namespace Database\Factories;

use App\Models\JobPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JobPost>
 */
class JobPostFactory extends Factory
{
    protected $model = JobPost::class;

    public function definition(): array
    {
        return [
            'external_id' => Str::uuid(),
            'source' => 'jobvision',
            'title' => $this->faker->jobTitle(),
            'company' => $this->faker->company(),
            'location' => $this->faker->city(),
            'description' => $this->faker->paragraphs(3, true),
            'skills' => $this->faker->randomElements(['PHP', 'Laravel', 'JavaScript', 'Python', 'SQL', 'AWS', 'Docker', 'Kubernetes'], 4),
            'experience_years' => $this->faker->numberBetween(0, 10),
            'employment_type' => 'full_time',
            'status' => 'active',
            'published_at' => now(),
            'acl_roles' => [],
            'content_hash' => Str::random(32),
            'payload' => [],
        ];
    }
}
