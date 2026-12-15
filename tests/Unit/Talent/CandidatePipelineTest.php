<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Models\Candidate;
use App\Services\Talent\Pipeline\CandidatePipeline;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Pure-unit coverage for the canonical applicant pipeline definition
 * (task-wbs-024): ordered stages, Persian labels, terminal flags,
 * validity and transition rules. No database required.
 */
class CandidatePipelineTest extends TestCase
{
    public function test_stages_are_defined_in_pipeline_order(): void
    {
        $keys = CandidatePipeline::keys();

        $this->assertSame([
            Candidate::STATUS_APPLIED,
            Candidate::STATUS_REVIEWED,
            Candidate::STATUS_SHORTLISTED,
            Candidate::STATUS_HIRED,
            Candidate::STATUS_REJECTED,
            Candidate::STATUS_ARCHIVED,
        ], $keys);
    }

    public function test_every_stage_has_a_persian_label(): void
    {
        foreach (CandidatePipeline::stages() as $stage) {
            $this->assertArrayHasKey('key', $stage);
            $this->assertArrayHasKey('label', $stage);
            $this->assertNotSame('', $stage['label']);
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $stage['label']);
        }
    }

    public function test_stage_labels_match_existing_board_labels(): void
    {
        $this->assertSame('درخواست داده', CandidatePipeline::labelFor(Candidate::STATUS_APPLIED));
        $this->assertSame('بررسی شده', CandidatePipeline::labelFor(Candidate::STATUS_REVIEWED));
        $this->assertSame('شورت‌لیست', CandidatePipeline::labelFor(Candidate::STATUS_SHORTLISTED));
        $this->assertSame('پذیرفته شده', CandidatePipeline::labelFor(Candidate::STATUS_HIRED));
        $this->assertSame('رد شده', CandidatePipeline::labelFor(Candidate::STATUS_REJECTED));
    }

    public function test_only_canonical_stages_are_valid(): void
    {
        $this->assertTrue(CandidatePipeline::isValid(Candidate::STATUS_APPLIED));
        $this->assertTrue(CandidatePipeline::isValid(Candidate::STATUS_HIRED));
        $this->assertFalse(CandidatePipeline::isValid('banana'));
        $this->assertFalse(CandidatePipeline::isValid(''));
    }

    public function test_terminal_stages_cannot_transition_out(): void
    {
        $this->assertTrue(CandidatePipeline::isTerminal(Candidate::STATUS_HIRED));
        $this->assertTrue(CandidatePipeline::isTerminal(Candidate::STATUS_REJECTED));
        $this->assertTrue(CandidatePipeline::isTerminal(Candidate::STATUS_ARCHIVED));
        $this->assertFalse(CandidatePipeline::isTerminal(Candidate::STATUS_APPLIED));
        $this->assertFalse(CandidatePipeline::isTerminal(Candidate::STATUS_SHORTLISTED));
    }

    public function test_forward_transitions_are_allowed(): void
    {
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_APPLIED, Candidate::STATUS_REVIEWED));
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_REVIEWED, Candidate::STATUS_SHORTLISTED));
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_SHORTLISTED, Candidate::STATUS_HIRED));
    }

    public function test_rejection_is_allowed_from_any_non_terminal_stage(): void
    {
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_APPLIED, Candidate::STATUS_REJECTED));
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_REVIEWED, Candidate::STATUS_REJECTED));
        $this->assertTrue(CandidatePipeline::canTransition(Candidate::STATUS_SHORTLISTED, Candidate::STATUS_REJECTED));
    }

    public function test_transitions_out_of_terminal_stages_are_rejected(): void
    {
        $this->assertFalse(CandidatePipeline::canTransition(Candidate::STATUS_HIRED, Candidate::STATUS_APPLIED));
        $this->assertFalse(CandidatePipeline::canTransition(Candidate::STATUS_REJECTED, Candidate::STATUS_REVIEWED));
        $this->assertFalse(CandidatePipeline::canTransition(Candidate::STATUS_ARCHIVED, Candidate::STATUS_APPLIED));
    }

    public function test_transitions_to_unknown_stages_are_rejected(): void
    {
        $this->assertFalse(CandidatePipeline::canTransition(Candidate::STATUS_APPLIED, 'banana'));
    }

    public function test_next_stage_follows_order_and_stops_at_hired(): void
    {
        $this->assertSame(Candidate::STATUS_REVIEWED, CandidatePipeline::next(Candidate::STATUS_APPLIED));
        $this->assertSame(Candidate::STATUS_SHORTLISTED, CandidatePipeline::next(Candidate::STATUS_REVIEWED));
        $this->assertSame(Candidate::STATUS_HIRED, CandidatePipeline::next(Candidate::STATUS_SHORTLISTED));
        $this->assertNull(CandidatePipeline::next(Candidate::STATUS_HIRED));
        $this->assertNull(CandidatePipeline::next(Candidate::STATUS_REJECTED));
        $this->assertNull(CandidatePipeline::next('banana'));
    }

    public function test_transition_to_invalid_stage_throws(): void
    {
        $candidate = new Candidate();
        $candidate->status = Candidate::STATUS_APPLIED;

        $this->expectException(InvalidArgumentException::class);
        $candidate->transitionTo('banana');
    }

    public function test_transition_out_of_terminal_stage_throws(): void
    {
        $candidate = new Candidate();
        $candidate->status = Candidate::STATUS_HIRED;

        $this->expectException(InvalidArgumentException::class);
        $candidate->transitionTo(Candidate::STATUS_APPLIED);
    }
}
