<?php

namespace App\Models\RBAC;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'target_type',
        'target_id',
        'changes',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    public $timestamps = true;

    protected $dates = ['deleted_at'];

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Accessor for formatted changes
    protected function formattedChanges(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => is_array($value) ? $value : json_decode($value, true) ?? [],
        );
    }

    // Scope for filtering by action type
    public function scopeAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    // Scope for filtering by date range
    public function scopeSince($query, \DateTimeInterface $date)
    {
        return $query->where('created_at', '>=', $date);
    }
}