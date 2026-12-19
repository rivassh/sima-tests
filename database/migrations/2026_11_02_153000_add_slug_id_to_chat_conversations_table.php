<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->uuid('slug_id')->nullable()->unique();
        });

        DB::table('chat_conversations')
            ->whereNull('slug_id')
            ->orderBy('id')
            ->chunkById(100, function ($conversations): void {
                foreach ($conversations as $conversation) {
                    DB::table('chat_conversations')
                        ->where('id', $conversation->id)
                        ->update(['slug_id' => (string) Str::uuid()]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropUnique('chat_conversations_slug_id_unique');
            $table->dropColumn('slug_id');
        });
    }
};
