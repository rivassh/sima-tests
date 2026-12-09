<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A single message inside a chat conversation.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string|null $uuid
 * @property string|null $error_uuid
 * @property string $role
 * @property string $content
 * @property array|null $metadata
 */
class ChatMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'chat_messages';

    protected $fillable = [
        'conversation_id',
        'uuid',
        'error_uuid',
        'role',
        'content',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'uuid' => 'string',
        'error_uuid' => 'string',
        'created_at' => 'datetime',
    ];

    /**
     * Guarantee every message carries a UUID. The `uuid` column is NOT NULL
     * (see the add_uuid_to_chat_messages migration), so generate one at
     * creation time when the caller did not supply it. This keeps direct
     * `ChatMessage::create([...])` calls (factories, fixtures, tests) valid
     * without each having to set `uuid` explicitly.
     */
    protected static function booted(): void
    {
        static::creating(function (ChatMessage $message): void {
            if (empty($message->uuid)) {
                $message->uuid = (string) Str::uuid();
            }
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }
}
