<?php

namespace App\Services\AI\Agents;

use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\AI\Contracts\ResponseInterface;
use Illuminate\Support\Str;

/**
 * Candidate screening agent using AI agentic orchestration.
 *
 * Implements multi-step candidate screening workflow using MimoAdapterClient
 * to evaluate, extract competencies, calculate match scores, and generate
 * reasoning for candidate assessment.
 *
 * @package App\Services\AI\Agents
 */
class CandidateScreeningAgent
{
    /** @var MimoAdapterClient */
    protected $mimoAdapter;

    /**
     * CandidateScreeningAgent constructor.
     *
     * @param MimoAdapterClient $mimoAdapter The Mimo adapter client for LLM interactions
     */
    public function __construct(MimoAdapterClient $mimoAdapter)
    {
        $this->mimoAdapter = $mimoAdapter;
    }

    /**
     * Evaluate a candidate against job requirements.
     *
     * @param array $candidateData Raw candidate data from repository
     * @param array $jobRequirements Job description requirements
     * @return ResponseInterface Evaluation response from LLM
     */
    public function evaluate(array $candidateData, array $jobRequirements): ResponseInterface
    {
        $messages = array_merge([
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Evaluate a candidate against job requirements and provide a comprehensive assessment including competency extraction, match scoring, and detailed reasoning.'
            ]
        ], [
            'role' => 'user',
            'content' => "Evaluate this candidate against these job requirements:\n\nCandidate data: " . json_encode($candidateData) . "\n\nJob requirements: " . json_encode($jobRequirements)
        ]);

        return $this->mimoAdapter->chatNonStreaming($messages);
    }

    /**
     * Extract competencies from candidate profile and experience.
     *
     * @param array $candidateData Raw candidate data
     * @return array Extracted competencies array
     */
    public function extractCompetencies(array $candidateData): array
    {
        $messages = array_merge([
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Extract key competencies from candidate profiles. Return only a JSON array of competency strings.'
            ]
        ], [
            'role' => 'user',
            'content' => "Extract competencies from this candidate profile:\n" . json_encode($candidateData)
        ]);

        $response = $this->mimoAdapter->chatNonStreaming($messages);
        $content = $response->getContent();

        // Parse JSON array from response
        $competencies = [];
        if (preg_match('/\[(.*?)\]/s', $content, $matches)) {
            $items = explode(',', $matches[1]);
            foreach ($items as $item) {
                $trimmed = trim($item, " \n\r\t[]'\"");
                if (!empty($trimmed)) {
                    $competencies[] = $trimmed;
                }
            }
        }

        return $competencies;
    }

    /**
     * Calculate match score between candidate and job requirements.
     *
     * @param array $candidateData Raw candidate data
     * @param array $jobRequirements Job description requirements
     * @return float Match score (0.0 - 1.0)
     */
    public function calculateMatchScore(array $candidateData, array $jobRequirements): float
    {
        $messages = array_merge([
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Calculate a match score between a candidate and job requirements. Return only a number between 0.0 and 1.0 with no other text.'
            ]
        ], [
            'role' => 'user',
            'content' => "Calculate match score (0.0 to 1.0) for this candidate against job requirements:\n\nCandidate: " . json_encode($candidateData) . "\n\nJob Requirements: " . json_encode($jobRequirements)
        ]);

        $response = $this->mimoAdapter->chatNonStreaming($messages);
        $content = trim($response->getContent());

        // Parse float from response
        if (preg_match('/([0-9]*\.?[0-9]+)/', $content, $matches)) {
            $score = (float)$matches[1];
            return max(0.0, min(1.0, $score));
        }

        return 0.5; // Default neutral score
    }

    /**
     * Generate reasoning for candidate evaluation.
     *
     * @param array $candidateData Raw candidate data
     * @param array $jobRequirements Job description requirements
     * @param float $matchScore Calculated match score
     * @return string Detailed reasoning text
     */
    public function generateReasoning(array $candidateData, array $jobRequirements, float $matchScore): string
    {
        $messages = array_merge([
            [
                'role' => 'system',
                'content' => 'You are an expert technical recruiter. Generate concise, detailed reasoning for a candidate evaluation. Be specific about strengths, gaps, and recommendations.'
            ]
        ], [
            'role' => 'user',
            'content' => "Generate evaluation reasoning for this candidate (match score: {$matchScore}):\n\nCandidate data: " . json_encode($candidateData) . "\n\nJob requirements: " . json_encode($jobRequirements)
        ]);

        $response = $this->mimoAdapter->chatNonStreaming($messages);
        return $response->getContent();
    }
}