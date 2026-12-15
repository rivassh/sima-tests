<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('candidate_id')
                ->constrained('candidates')
                ->cascadeOnDelete();
            $table->foreignUuid('job_post_id')->nullable()
                ->constrained('job_posts')
                ->nullOnDelete();
            $table->string('title')->index();
            $table->text('description')->nullable();
            $table->enum('type', ['phone', 'video', 'onsite', 'technical', 'culture'])->default('video');
            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'cancelled', 'no_show'])->default('scheduled');
            $table->timestamp('scheduled_at')->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone')->default('UTC');
            $table->string('location')->nullable(); // physical address or video link
            $table->string('video_link')->nullable();
            $table->text('agenda')->nullable();
            $table->foreignUuid('interviewer_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('interviewer_notes')->nullable();
            $table->integer('duration_minutes')->default(30);
            $table->timestamps();

            $table->index(['candidate_id', 'scheduled_at']);
            $table->index(['interviewer_id', 'scheduled_at']);
        });

        Schema::create('interview_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('interview_id')
                ->constrained('interviews')
                ->cascadeOnDelete();
            $table->foreignUuid('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->enum('role', ['interviewer', 'observer', 'hiring_manager'])->default('interviewer');
            $table->boolean('confirmed')->default(false);
            $table->timestamps();

            $table->unique(['interview_id', 'user_id']);
        });

        Schema::create('interviewer_availability', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->date('date')->index();
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'date', 'start_time']);
            $table->index(['user_id', 'is_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interviewer_availability');
        Schema::dropIfExists('interview_participants');
        Schema::dropIfExists('interviews');
    }
};
