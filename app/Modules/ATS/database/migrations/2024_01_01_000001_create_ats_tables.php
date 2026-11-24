<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ats_job_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('external_id')->nullable()->index();
            $table->string('source')->nullable();
            $table->string('title');
            $table->string('department')->nullable();
            $table->string('location')->nullable();
            $table->string('employment_type')->nullable();
            $table->text('description')->nullable();
            $table->json('requirements_matrix')->nullable();
            $table->json('raw_requirements')->nullable();
            $table->string('status')->default('active');
            $table->unsignedInteger('openings')->default(1);
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ats_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_post_id')->constrained('ats_job_posts')->onDelete('cascade');
            $table->foreignUuid('candidate_id')->constrained('candidates')->onDelete('cascade');
            $table->string('source')->nullable();
            $table->string('status')->default('applied');
            $table->json('parsed_profile')->nullable();
            $table->json('screening_result')->nullable();
            $table->float('screening_score')->nullable();
            $table->timestamp('applied_at')->useCurrent();
            $table->timestamp('screened_at')->nullable();
            $table->timestamps();

            $table->index(['job_post_id', 'status']);
            $table->index(['candidate_id', 'job_post_id']);
        });

        Schema::create('ats_shortlists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_post_id')->constrained('ats_job_posts')->onDelete('cascade');
            $table->string('name');
            $table->text('rationale')->nullable();
            $table->json('candidates')->nullable();
            $table->unsignedInteger('limit')->default(5);
            $table->string('status')->default('draft');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['job_post_id', 'status']);
        });

        Schema::create('ats_shortlist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shortlist_id')->constrained('ats_shortlists')->onDelete('cascade');
            $table->foreignUuid('candidate_id')->constrained('candidates')->onDelete('cascade');
            $table->unsignedInteger('rank');
            $table->float('overall_score');
            $table->text('rationale')->nullable();
            $table->json('verdicts')->nullable();
            $table->timestamps();

            $table->index(['shortlist_id', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ats_shortlist_items');
        Schema::dropIfExists('ats_shortlists');
        Schema::dropIfExists('ats_applications');
        Schema::dropIfExists('ats_job_posts');
    }
};
