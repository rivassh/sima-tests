<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_suggestions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('conversation_id')->nullable();
            $table->text('user_query');
            $table->string('suggested_tool');
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_suggestions');
    }
};
