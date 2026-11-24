<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A chat conversation thread.
 *
 * @property int $id
 * @property string $slug_id
 * @property string|null $user_id
 * @property string|null $guest_uuid
 * @property string|null $title
 * @property array|null $context
 */
class ChatConversation extends Model
{
    public $timestamps = true;

    protected $table = 'chat_conversations';

    protected $fillable = [
        'user_id',
        'guest_uuid',
        'title',
        'context',
    ];

    protected $casts = [
        'user_id' => 'string',
        'guest_uuid' => 'string',
        'context' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $conversation): void {
            if (empty($conversation->slug_id)) {
                $conversation->slug_id = (string) Str::uuid();
            }
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(ChatGuest::class, 'guest_uuid', 'uuid');
    }
}
