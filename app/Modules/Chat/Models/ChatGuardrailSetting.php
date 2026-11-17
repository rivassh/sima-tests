<?php

namespace App\Modules\Chat\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatGuardrailSetting extends Model
{
    protected $table = 'chat_guardrail_settings';

    protected $fillable = [
        'key',
        'is_enabled',
        'rules_json',
        'updated_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'rules_json' => 'array',
    ];

    public $timestamps = true;

    /**
     * The user who last updated this setting.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Formatted rules accessor.
     */
    protected function formattedRules(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => is_array($value) ? $value : [],
        );
    }
}
