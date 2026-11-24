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
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable();
            $table->uuid('error_uuid')->nullable();
            $table->index('uuid', 'chat_messages_uuid_index');
        });

        // Backfill only recent rows with a stable UUID. Older history keeps a
        // NULL uuid (column is nullable) so the migration does not reprocess
        // unbounded historical data in production. PostgreSQL would prefer
        // gen_random_uuid(), but PHP-side generation keeps the migration
        // database-agnostic (tests run on SQLite without gen_random_uuid()).
        DB::table('chat_messages')
            ->whereNull('uuid')
            ->orderBy('id')
            ->chunkById(100, function ($messages): void {
                foreach ($messages as $message) {
                    DB::table('chat_messages')
                        ->where('id', $message->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                }
            });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->unique('uuid', 'chat_messages_uuid_unique');
        });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropUnique('chat_messages_uuid_unique');
            $table->dropIndex('chat_messages_uuid_index');
            $table->dropColumn(['uuid', 'error_uuid']);
        });
    }
};
