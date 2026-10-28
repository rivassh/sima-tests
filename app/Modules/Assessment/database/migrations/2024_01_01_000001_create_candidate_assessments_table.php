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
            $table->string('shortlist_id')->nullable()->index();
            $table->string('shortlist_item_id')->nullable()->index();
            $table->string('assessment_template_id')->nullable()->index();
            $table->string('candidate_id')->nullable()->index();
            $table->string('job_title')->default('Unknown');
            $table->decimal('technical_score', 8, 2)->default(null)->nullable();
            $table->decimal('cultural_score', 8, 2)->default(null)->nullable();
            $table->decimal('overall_score', 8, 2)->default(null)->nullable();
            $table->json('reasoning')->default(null)->nullable();
            $table->boolean('shortlisted')->default(true)->nullable();
            $table->string('status')->default('scheduled');
            $table->timestamp('timestamp')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_assessments');
    }
};