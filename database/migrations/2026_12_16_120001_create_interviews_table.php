<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Staging already has an interviews table from the earlier compatibility
     * migration (uuid id/candidate_id, plus the legacy interview_* columns).
     * This migration is idempotent: it adds the reminder/multi-interviewer
     * columns when the table exists, and creates a schema that matches the
     * Interview model (UUID primary key, UUID candidate_id) on fresh installs.
     */
    public function up(): void
    {
        if (Schema::hasTable('interviews')) {
            Schema::table('interviews', function (Blueprint $table) {
                if (! Schema::hasColumn('interviews', 'meeting_url')) {
                    $table->string('meeting_url')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'interviewer_name')) {
                    $table->string('interviewer_name')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'interviewer_email')) {
                    $table->string('interviewer_email')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'interviewers')) {
                    $table->json('interviewers')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'notes')) {
                    $table->text('notes')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'reminder_schedule')) {
                    $table->json('reminder_schedule')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'last_reminder_sent_at')) {
                    $table->timestamp('last_reminder_sent_at')->nullable();
                }
                if (! Schema::hasColumn('interviews', 'reminder_attempts')) {
                    $table->integer('reminder_attempts')->default(0);
                }
                if (! Schema::hasColumn('interviews', 'reminders_enabled')) {
                    $table->boolean('reminders_enabled')->default(true);
                }
            });

            return;
        }

        Schema::create('interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('candidate_id')->constrained('candidates')->cascadeOnDelete();
            $table->foreignId('job_post_id')->nullable()->constrained('job_posts')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type')->default('video');
            $table->string('status')->default('scheduled');
            $table->dateTime('scheduled_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('timezone')->default('UTC');
            $table->string('location')->nullable();
            $table->string('video_link')->nullable();
            $table->text('agenda')->nullable();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('interviewer_notes')->nullable();
            $table->integer('duration_minutes')->default(60);
            $table->string('meeting_url')->nullable();
            $table->string('interviewer_name')->nullable();
            $table->string('interviewer_email')->nullable();
            $table->json('interviewers')->nullable();
            $table->text('notes')->nullable();
            $table->json('reminder_schedule')->nullable();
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