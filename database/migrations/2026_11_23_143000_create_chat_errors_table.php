<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_errors', function (Blueprint $table): void {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('conversation_id')->nullable()->constrained('chat_conversations', 'slug_id')->nullOnDelete();
            $table->uuid('message_uuid')->nullable();
            $table->string('code');
            $table->text('message');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_errors');
    }
};
