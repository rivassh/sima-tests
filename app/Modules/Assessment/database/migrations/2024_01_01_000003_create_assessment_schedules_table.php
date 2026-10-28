<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('candidate_assessment_id')->index();
            $table->string('shortlist_id')->index();
            $table->string('shortlist_item_id')->index();
            $table->uuid('assessment_template_id')->index();
            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'cancelled', 'rejected'])->default('scheduled');
            $table->datetime('scheduled_at')->nullable();
            $table->datetime('completed_at')->nullable();
            $table->float('score')->nullable();
            $table->json('result_data')->nullable();
            $table->timestamps();

            $table->foreign('candidate_assessment_id')->references('id')->on('candidate_assessments')->onDelete('cascade');
            $table->foreign('shortlist_id')->references('id')->on('ats_shortlists')->onDelete('cascade');
            $table->foreign('shortlist_item_id')->references('id')->on('ats_shortlist_items')->onDelete('cascade');
            $table->foreign('assessment_template_id')->references('id')->on('assessment_templates')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_schedules');
    }
};