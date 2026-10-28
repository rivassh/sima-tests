<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('shortlist_id')->nullable()->index();
            $table->uuid('shortlist_item_id')->nullable()->index();
            $table->uuid('assessment_template_id')->nullable()->index();
            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'rejected'])->default('scheduled');
            $table->float('technical_score')->nullable();
            $table->float('cultural_score')->nullable();
            $table->text('feedback')->nullable();
            $table->json('interview_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('shortlist_id')->references('id')->on('ats_shortlists')->onDelete('set null');
            $table->foreign('shortlist_item_id')->references('id')->on('ats_shortlist_items')->onDelete('set null');
            $table->foreign('assessment_template_id')->references('id')->on('assessment_templates')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_assessments');
    }
};