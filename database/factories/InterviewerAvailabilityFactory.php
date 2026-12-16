<?php

namespace Database\Factories;

use App\Models\InterviewerAvailability;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterviewerAvailabilityFactory extends Factory
{
    protected $model = InterviewerAvailability::class;

    public function definition(): array
    {
        return [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => null,
            'date' => $this->faker->dateBetween('+1 day', '+30 days'),
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_available' => true,
        ];
    }
}
