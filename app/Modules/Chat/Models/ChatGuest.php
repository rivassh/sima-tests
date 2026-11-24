<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest chat session. Guests are not authenticated; their identity is
 * tracked by a UUID (and optional token) so conversations can be linked to a
 * guest across page reloads without requiring auth.
 *
 * @property string $uuid
 * @property string|null $token
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class ChatGuest extends Model
{
    public $timestamps = true;

    protected $table = 'chat_guests';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'uuid',
        'token',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'uuid' => 'string',
    ];

    public function conversations(): HasMany
    {
        return $this->hasMany(ChatConversation::class, 'guest_uuid', 'uuid');
    }
}
