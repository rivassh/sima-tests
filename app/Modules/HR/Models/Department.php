<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Department extends Model
{
    protected $table = 'departments';

    protected $fillable = [
        'name',
        'code',
        'is_active',
        'description',
        'parent_id',
        'manager_id',
        'location',
        'budget',
        'headcount',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'headcount' => 'integer',
        'is_active' => 'boolean',
    ];

    // Self-referencing for hierarchical departments
    public function parent(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'department_hierarchy', 'child_id', 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    // Manager of department
    public function manager(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'department_managers', 'department_id', 'user_id');
    }

    // Employees in department
    public function employees(): HasMany
    {
        return $this->hasMany(User::class, 'department_id');
    }

    // Tree structure helper
    public function getTreeAttribute()
    {
        return $this->with(['children' => fn($q) => $q->with('children')])->first();
    }

    // Get full path from root
    public function getPathAttribute()
    {
        $path = [$this->name];
        $parent = $this->parent;

        while ($parent) {
            array_unshift($path, $parent->name);
            $parent = $parent->parent;
        }

        return implode(' / ', $path);
    }

    // Department type constants
    public const TYPES = [
        'executive' => 'Executive',
        'engineering' => 'Engineering',
        'marketing' => 'Marketing',
        'sales' => 'Sales',
        'hr' => 'Human Resources',
        'finance' => 'Finance',
        'operations' => 'Operations',
        'legal' => 'Legal',
    ];
}