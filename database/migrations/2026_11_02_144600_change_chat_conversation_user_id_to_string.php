<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->string('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $hasNonUuidUserId = DB::table('chat_conversations')
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->contains(fn ($userId) => ! Str::isUuid((string) $userId));

        if ($hasNonUuidUserId) {
            throw new RuntimeException('Cannot revert chat_conversations.user_id to UUID while non-UUID user IDs exist.');
        }

        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->uuid('user_id')->nullable()->change();
        });
    }
};
