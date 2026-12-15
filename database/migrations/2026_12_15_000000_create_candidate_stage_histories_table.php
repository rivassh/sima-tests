<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Applicant pipeline stage history (task-wbs-024).
 *
 * Every candidate stage transition (applied → reviewed → shortlisted →
 * hired / rejected / archived) appends one row here via
 * Candidate::transitionTo(), giving recruiters a full audit trail of
 * who moved the applicant where, when, and why. The kanban board
 * (task-wbs-025) and the stage-history endpoint read from this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_stage_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('candidate_id')
                ->constrained('candidates')
                ->cascadeOnDelete();
            $table->string('from_stage', 32)->nullable();
            $table->string('to_stage', 32);
            $table->foreignUuid('changed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['candidate_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_stage_histories');
    }
};
