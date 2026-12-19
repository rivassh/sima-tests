<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('interview_id')
                ->constrained('interviews')
                ->cascadeOnDelete();
            $table->integer('offset_minutes');
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();

            $table->index(['interview_id', 'offset_minutes']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_reminders');
    }
};
