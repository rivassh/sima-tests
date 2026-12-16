<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use Illuminate\Contracts\Config\Repository;

class ToolChainService
{
    public function __construct(
        private ChatProviderInterface $provider,
        private Repository $config,
    ) {}

    /**
     * Run the configured tool chain for a topic. Each stage is a single LLM
     * call with tool_choice constrained to that stage's tool. Terminates early
     * when a stage returns final_answer.
     *
     * @param  array  $tools  Registered tools keyed by name
     */
    public function run(array $messages, string $model, float $temperature, ?int $maxTokens, ?string $topicSlug, array $tools): array
    {
        $chain = $this->config->get("topics.{$topicSlug}.tool_chain", []);

        $results = [];
        foreach ($chain as $stageTool) {
            if (! isset($tools[$stageTool])) {
                continue;
            }

            $response = $this->provider->completeWithTools(
                $messages,
                [$tools[$stageTool]],
                $model,
                $temperature,
                $maxTokens,
                $stageTool
            );

            $results[] = [
                'stage' => $stageTool,
                'response' => $response,
            ];

            if ($stageTool === 'final_answer') {
                break;
            }
        }

        return $results;
    }
}
