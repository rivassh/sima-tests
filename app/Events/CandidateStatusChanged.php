<?php

declare(strict_types=1);

namespace App\Events;

use App\Database\Models\Candidate;

/**
 * Event emitted when a candidate's status changes in the recruitment pipeline.
 *
 * @package App\Events
 */
class CandidateStatusChanged
{
    /**
     * The candidate whose status changed.
     *
     * @var string
     */
    public string $candidateId;

    /**
     * The previous status before the change.
     *
     * @var string
     */
    public string $previousStatus;

    /**
     * The new status after the change.
     *
     * @var string
     */
    public string $newStatus;

    /**
     * Create a new event instance.
     *
     * @param string $candidateId Candidate UUID
     * @param string $previousStatus Previous status
     * @param string $newStatus New status
     */
    public function __construct(
        string $candidateId,
        string $previousStatus,
        string $newStatus
    ) {
        $this->candidateId = $candidateId;
        $this->previousStatus = $previousStatus;
        $this->newStatus = $newStatus;
    }
}