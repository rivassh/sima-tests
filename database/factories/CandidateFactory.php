<?php

namespace Database\Factories;

use App\Models\Candidate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Candidate>
 */
class CandidateFactory extends Factory
{
    protected $model = Candidate::class;

    public function definition(): array
    {
        return [
            'id' => Str::uuid(),
            'external_id' => Str::uuid(),
            'source' => 'jobvision',
            'full_name' => $this->faker->name(),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
            'location' => $this->faker->city(),
            'status' => Candidate::STATUS_APPLIED,
            'experience_years' => $this->faker->numberBetween(0, 20),
            'expected_salary' => $this->faker->numberBetween(30000, 150000),
            'currency' => 'USD',
            'skills' => $this->faker->randomElements(['PHP', 'Laravel', 'JavaScript', 'Python', 'SQL', 'AWS', 'Docker', 'Kubernetes'], 3),
            'employment_type' => 'full_time',
            'education_level' => $this->faker->randomElement(['bachelor', 'master', 'phd', 'high_school']),
            'source_url' => $this->faker->url(),
            'hash' => Str::random(32),
            'raw_profile' => [],
        ];
    }
}
