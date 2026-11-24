<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }
}
