<?php

namespace Database\Factories;

use App\Models\Interview;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterviewFactory extends Factory
{
    protected $model = Interview::class;

    public function definition(): array
    {
        return [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'candidate_id' => null,
            'job_post_id' => null,
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->paragraph(),
            'type' => $this->faker->randomElement(['phone', 'video', 'onsite', 'technical', 'culture']),
            'status' => 'scheduled',
            'scheduled_at' => $this->faker->dateTimeBetween('+1 day', '+30 days'),
            'ends_at' => null,
            'timezone' => 'UTC',
            'location' => $this->faker->optional()->address(),
            'video_link' => $this->faker->optional()->url(),
            'agenda' => $this->faker->optional()->paragraph(),
            'interviewer_id' => null,
            'interviewer_notes' => null,
            'duration_minutes' => 30,
        ];
    }
}
