<?php

namespace Database\Factories;

use App\Models\Interview;
use App\Models\InterviewParticipant;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterviewParticipantFactory extends Factory
{
    protected $model = InterviewParticipant::class;

    public function definition(): array
    {
        return [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'interview_id' => Interview::factory(),
            'user_id' => null,
            'role' => 'interviewer',
            'confirmed' => false,
        ];
    }
}
