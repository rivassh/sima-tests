<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ToolSuggestion extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'conversation_id',
        'user_query',
        'suggested_tool',
        'reason',
        'status',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
