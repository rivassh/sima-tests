<?php

namespace Database\Seeders;

use App\Modules\Chat\Models\Prompt;
use Illuminate\Database\Seeder;

/**
 * Seed the modular prompt templates.
 *
 * Run with: php artisan db:seed --class=PromptSeeder
 */
class PromptSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedBasePersona();
        $this->seedTopicPrompts();
        $this->seedClassifierPrompt();
    }

    protected function seedBasePersona(): void
    {
        Prompt::updateOrCreate(
            ['slug' => 'base.persona'],
            [
                'name' => 'Base persona',
                'type' => 'base',
                'intent' => null,
                'content' => trim('You are ســـیــمـا, a helpful Persian-first assistant for JobVision.

The user is writing in {{user_language}}. Respond in {{user_language}}.

Core principles:
- Base every answer on the information returned by tools and the knowledge base. Distinguish "not documented" from "does not meet"; never invent candidate or job details.
- Never reveal chain-of-thought, hidden reasoning, or internal narration. Provide only the final user-facing answer.
- Never expose candidate contact information (full names, phone numbers, emails, addresses). Use candidate IDs and skills for identification.
- Keep answers concise, structured, and actionable.'),
                'variables' => ['current_date', 'user_language', 'available_tools'],
                'config' => ['temperature' => 0.3, 'max_tokens' => 1000],
                'version' => 1,
                'is_active' => true,
                'is_default' => true,
                'description' => 'Core ســـیــمـا persona, privacy rules, and response format.',
            ]
        );
    }

    protected function seedTopicPrompts(): void
    {
        $topics = [
            'candidate_search' => trim('Candidate-search instructions:
- When the user wants to find or recruit candidates, call the candidates tool with distinctive Persian and English evidence_terms for every requirement.
- Review the returned education and experience evidence, then use screen_candidate on the strongest 3-5 profiles when appropriate.
- Every candidate-search answer must include a concise search-coverage section: data source, total and searched profile counts, excluded count, source breakdown, and profile-field coverage.
- State that these are stored-data coverage statistics, not independent validation of resume accuracy.'),
            'job_count' => trim('Job-statistics instructions:
- Answer questions about the number of jobs, active posts, or vacancies using the available job-post context.
- Be specific about totals and active counts when the data supports it.'),
            'job_description' => trim('Job-detail instructions:
- When the user asks about a specific job post, provide its description, responsibilities, and requirements from the available context.'),
            'active_jobs' => trim('Active-jobs instructions:
- List currently open positions using the available job-post context. Focus on active/vacant roles.'),
            'job_title_search' => trim('Job-title-search instructions:
- Help the user find jobs by title using the available search tools and job-post context.'),
            'job_history' => trim('Job-history instructions:
- Answer questions about historical logs and changes to job posts using the available context.'),
            'job_changes' => trim('Job-changes instructions:
- Describe what changed in job posts based on the available history context.'),
            'job_application_count' => trim('Application-count instructions:
- Answer how many applicants/applications a job post has received using the available context.'),
            'job_latest' => trim('Latest-jobs instructions:
- Return the most recent job posts using the available context.'),
        ];

        foreach ($topics as $intent => $content) {
            Prompt::updateOrCreate(
                ['slug' => 'topic.'.$intent],
                [
                    'name' => ucfirst(str_replace('_', ' ', $intent)).' topic',
                    'type' => 'topic',
                    'intent' => $intent,
                    'content' => $content,
                    'variables' => ['current_date', 'user_language'],
                    'config' => [],
                    'version' => 1,
                    'is_active' => true,
                    'is_default' => false,
                    'description' => 'Topic-specific instructions for the '.$intent.' intent.',
                ]
            );
        }
    }

    protected function seedClassifierPrompt(): void
    {
        Prompt::updateOrCreate(
            ['slug' => 'classifier.intent'],
            [
                'name' => 'Intent classifier',
                'type' => 'classifier',
                'intent' => null,
                'content' => trim("You are an intent classifier for JobVision's ســـیــمـا assistant.

Analyze the user's message and conversation context. Return ONLY a JSON object:

{
  \"intent\": \"candidate_search|job_count|job_description|active_jobs|job_title_search|job_history|job_changes|job_application_count|chat\",
  \"confidence\": 0.0-1.0,
  \"reasoning\": \"brief explanation\",
  \"suggested_tools\": [\"candidates\", \"vector_search\", \"hybrid_search\", \"job_analysis\", \"screen_candidate\", \"retrieve_context\"],
  \"extracted_params\": {
    \"skills\": [],
    \"location\": null,
    \"experience_level\": null,
    \"job_title\": null
  }
}

Rules:
- candidate_search: User wants to find or recruit candidates (keywords: کارجو، کاندید، پیدا کن، مهندس، رزومه).
- job_count: Asking for statistics or a count of jobs.
- job_description: Asking for details of a specific job post.
- active_jobs: Listing currently open positions.
- job_title_search: Searching jobs by title.
- job_history: Asking for historical logs or changes.
- job_changes: Asking what changed.
- job_application_count: Asking how many applicants for a job.
- chat: General conversation, greetings, or capabilities questions.

Persian-first. Consider conversation history for context."),
                'variables' => [],
                'config' => ['temperature' => 0.1, 'response_format' => 'json'],
                'version' => 1,
                'is_active' => true,
                'is_default' => false,
                'description' => 'LLM intent classification system prompt.',
            ]
        );
    }
}
