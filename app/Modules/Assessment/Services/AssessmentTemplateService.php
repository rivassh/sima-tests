<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\AssessmentTemplate;
use Illuminate\Support\Collection;

class AssessmentTemplateService
{
    public function createTemplate(array $data): AssessmentTemplate
    {
        $template = AssessmentTemplate::create($data);

        return $template;
    }

    public function getTemplateById(string $id): ?AssessmentTemplate
    {
        return AssessmentTemplate::find($id);
    }

    public function getAllActiveTemplates(): Collection
    {
        return AssessmentTemplate::where('is_active', true)->get();
    }

    public function getTemplatesByType(string $type): Collection
    {
        return AssessmentTemplate::where('type', $type)->where('is_active', true)->get();
    }

    public function updateTemplate(string $id, array $data): bool
    {
        $template = AssessmentTemplate::findOrFail($id);
        $template->update($data);

        return true;
    }

    public function deleteTemplate(string $id): bool
    {
        $template = AssessmentTemplate::findOrFail($id);
        $template->delete();

        return true;
    }

    public function seedDefaultTemplates(): void
    {
        $defaultTemplates = [
            [
                'name' => 'Technical Assessment',
                'type' => 'technical',
                'description' => 'Technical skills and problem-solving abilities assessment',
                'weight' => 0.6,
                'config' => [
                    'test_types' => ['coding', 'system_design', 'debugging'],
                    'time_limit' => 3600,
                    'passing_score' => 0.6,
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Behavioral Assessment',
                'type' => 'behavioral',
                'description' => 'Behavioral traits and cultural fit assessment',
                'weight' => 0.3,
                'config' => [
                    'assessment_methods' => ['interview', 'personality_test', 'situational'],
                    'time_limit' => 1800,
                    'passing_score' => 0.7,
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Cognitive Assessment',
                'type' => 'cognitive',
                'description' => 'Cognitive abilities and reasoning skills assessment',
                'weight' => 0.1,
                'config' => [
                    'test_types' => ['logical_reasoning', 'numerical_reasoning', 'verbal_reasoning'],
                    'time_limit' => 2400,
                    'passing_score' => 0.5,
                ],
                'is_active' => true,
            ],
        ];

        foreach ($defaultTemplates as $templateData) {
            $templateData['id'] = (string) \Illuminate\Support\Str::uuid();
            AssessmentTemplate::firstOrCreate(
                ['name' => $templateData['name']],
                $templateData
            );
        }
    }
}