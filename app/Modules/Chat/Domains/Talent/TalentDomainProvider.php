<?php

namespace App\Modules\Chat\Domains\Talent;

use App\Modules\Chat\Contracts\DomainProviderInterface;
use App\Modules\Chat\Services\JobProfileRegistry;
use App\Modules\Chat\Tools\CandidatesTool;
use App\Modules\Chat\Tools\JobAnalysisTool;
use App\Modules\Chat\Tools\ScheduleInterviewTool;
use App\Modules\Chat\Tools\ScreenCandidateTool;
use App\Modules\Chat\Tools\ToolRegistry;

/**
 * Talent domain provider.
 *
 * Handles candidate search related intents and registers talent tools.
 */
class TalentDomainProvider implements DomainProviderInterface
{
    public function domain(): string
    {
        return 'talent';
    }

    public function supportedIntents(): array
    {
        return ['candidate_search'];
    }

    public function intentMetadata(): array
    {
        return [
            'candidate_search' => [
                'description' => 'User wants to find, search for, or recruit candidates matching specific job requirements or skills.',
                'collection' => 'candidates',
                'examples' => [
                    'Find candidates for a mechanical engineer role',
                    'Search for HPHT mechanical engineers',
                    'کارجویان مرتبط با مهندسی مکانیک را پیدا کن',
                    'نیاز به یک کارشناس آزمایشگاه داریم',
                    'Show me candidates with Python and Django experience',
                ],
            ],
        ];
    }

    public function registerTools(ToolRegistry $registry): void
    {
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new ScreenCandidateTool(
            app(\App\Services\AI\Contracts\LLMClientInterface::class),
            app(\App\Services\Talent\CandidateSourceFactory::class)
        ));
        $registry->registerTool(new JobAnalysisTool(
            app(\App\Modules\Chat\Contracts\ChatProviderInterface::class)
        ));
        $registry->registerTool(new ScheduleInterviewTool);
    }

    public function resolveProfile(string $intent, array $messages): ?array
    {
        if ($intent !== 'candidate_search') {
            return null;
        }

        $lastUserMessage = $this->getLastUserMessage($messages);
        if ($lastUserMessage === null) {
            return null;
        }

        $profile = JobProfileRegistry::matchFromMessage((string) ($lastUserMessage['content'] ?? ''));
        if ($profile === false) {
            return null;
        }

        $requirements = JobProfileRegistry::getRequirements($profile['title']);
        if ($requirements === []) {
            return null;
        }

        return ['profile' => $profile, 'requirements' => $requirements];
    }

    public function suggestToolCall(string $intent, array $messages, ?array $profile): ?array
    {
        if ($intent !== 'candidate_search') {
            return null;
        }

        if ($profile === null) {
            return null;
        }

        return [
            'name' => 'candidates',
            'arguments' => [
                'job_requirements' => $profile['requirements'],
                'limit' => 5,
            ],
        ];
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user');
        if (empty($userMessages)) {
            return null;
        }

        return end($userMessages);
    }
}