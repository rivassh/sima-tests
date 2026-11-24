<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table): void {
            $table->uuid('guest_uuid')->nullable()->index('chat_conversations_guest_uuid_index');
        });
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table): void {
            $table->dropIndex('chat_conversations_guest_uuid_index');
            $table->dropColumn('guest_uuid');
        });
    }
};
