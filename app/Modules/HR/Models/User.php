<?php

namespace App\Modules\HR\Models;

use App\Models\Concerns\HasUserIdentity;
use App\Models\Concerns\HasWildcardPermissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use Authorizable;
    use HasFactory;
    use HasRoles;
    use HasUserIdentity;
    use HasWildcardPermissions {
        HasWildcardPermissions::hasAnyPermission insteadof HasRoles;
    }
    use Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'department_id',
        'manager_id',
        'hire_date',
        'employment_type',
        'status',
        'phone_number',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'hire_date' => 'datetime',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Department relationship (one-to-one)
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // Manager relationship (self-referential)
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    // Subordinates relationship
    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    // Reporting line
    public function reportingLine()
    {
        return $this->hasMany(self::class, 'manager_id')->with('subordinates');
    }

    // Employment type
    public const EMPLOYMENT_TYPES = [
        'full_time' => 'Full Time',
        'part_time' => 'Part Time',
        'contract' => 'Contract',
        'intern' => 'Intern',
    ];

    // Status
    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'on_leave' => 'On Leave',
        'terminated' => 'Terminated',
    ];
}
