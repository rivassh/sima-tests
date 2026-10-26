<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Event emitted when a department is reorganized.
 *
 * @package App\Events
 */
class DepartmentReorganized
{
    /**
     * The department that was reorganized.
     *
     * @var string
     */
    public string $departmentId;

    /**
     * The user who performed the reorganization.
     *
     * @var string
     */
    public string $reorganizedBy;

    /**
     * The number of employees in the department after reorganization.
     *
     * @var int
     */
    public int $employeeCount;

    /**
     * Create a new event instance.
     *
     * @param string $departmentId Department UUID
     * @param string $reorganizedBy User ID
     * @param int $employeeCount Employee count
     */
    public function __construct(
        string $departmentId,
        string $reorganizedBy,
        int $employeeCount
    ) {
        $this->departmentId = $departmentId;
        $this->reorganizedBy = $reorganizedBy;
        $this->employeeCount = $employeeCount;
    }
}