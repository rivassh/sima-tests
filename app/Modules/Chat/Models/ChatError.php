<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A persisted chat error, linked to a conversation and/or message by UUID.
 *
 * @property string $uuid
 * @property string|null $conversation_id
 * @property string|null $message_uuid
 * @property string $code
 * @property string $message
 * @property array|null $metadata
 */
class ChatError extends Model
{
    public $timestamps = true;

    protected $table = 'chat_errors';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'uuid',
        'conversation_id',
        'message_uuid',
        'code',
        'message',
        'metadata',
    ];

    protected $casts = [
        'uuid' => 'string',
        'conversation_id' => 'string',
        'message_uuid' => 'string',
        'metadata' => 'array',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id', 'slug_id');
    }
}
