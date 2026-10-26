<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Event emitted when a permission or role is updated in the RBAC system.
 *
 * @package App\Events
 */
class PermissionUpdated
{
    /**
     * The role that was updated.
     *
     * @var string
     */
    public string $role;

    /**
     * The action performed (create, update, delete).
     *
     * @var string
     */
    public string $action;

    /**
     * The permission that was affected.
     *
     * @var string
     */
    public string $permission;

    /**
     * Create a new event instance.
     *
     * @param string $role Role name
     * @param string $action Action performed
     * @param string $permission Permission name
     */
    public function __construct(
        string $role,
        string $action,
        string $permission
    ) {
        $this->role = $role;
        $this->action = $action;
        $this->permission = $permission;
    }
}