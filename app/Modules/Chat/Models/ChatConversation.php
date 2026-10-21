<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat conversation thread.
 *
 * @property int $id
 * @property string|null $user_id
 * @property string|null $title
 */
class ChatConversation extends Model
{
    public $timestamps = true;

    protected $table = 'chat_conversations';

    protected $fillable = [
        'user_id',
        'title',
    ];

    protected $casts = [
        'user_id' => 'string',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }
}
