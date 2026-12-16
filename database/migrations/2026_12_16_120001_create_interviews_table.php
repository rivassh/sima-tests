<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('status', ['scheduled', 'completed', 'cancelled', 'no_show'])->default('scheduled');
            $table->dateTime('scheduled_at');
            $table->integer('duration_minutes')->default(60);
            $table->string('location')->nullable();
            $table->string('meeting_url')->nullable();
            $table->string('interviewer_name')->nullable();
            $table->string('interviewer_email')->nullable();
            $table->json('interviewers')->nullable(); // array of {name, email, role}
            $table->text('notes')->nullable();
            $table->json('reminder_schedule')->nullable(); // array of reminder timestamps
            $table->timestamp('last_reminder_sent_at')->nullable();
            $table->integer('reminder_attempts')->default(0);
            $table->boolean('reminders_enabled')->default(true);
            $table->timestamps();

            $table->index(['candidate_id', 'scheduled_at']);
            $table->index(['status', 'scheduled_at']);
            $table->index(['last_reminder_sent_at', 'reminders_enabled']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('interviews');
    }
};
