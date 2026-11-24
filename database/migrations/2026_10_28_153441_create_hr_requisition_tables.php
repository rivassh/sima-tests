<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // HR Requisitions table for workforce planning
        Schema::create('hr_requisitions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->foreignUuid('job_post_id')->nullable()->constrained('ats_job_posts')->onDelete('set null');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('department_name')->nullable();
            $table->string('department_code')->nullable();
            $table->integer('headcount')->default(1);
            $table->integer('openings')->default(1);
            $table->string('employment_type')->nullable(); // full_time, part_time, contract, intern
            $table->string('location')->nullable();
            $table->decimal('budget', 15, 2)->nullable();
            $table->decimal('salary_range_min', 15, 2)->nullable();
            $table->decimal('salary_range_max', 15, 2)->nullable();
            $table->json('required_skills')->nullable();
            $table->integer('required_experience_years')->nullable();
            $table->string('required_education')->nullable();
            $table->string('priority')->default('medium'); // low, medium, high, critical
            $table->string('status')->default('draft'); // draft, pending, approved, rejected, cancelled, fulfilled
            $table->foreignId('requested_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->date('expected_hire_date')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->string('source')->default('hr');
            $table->string('external_id')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['department_id', 'status']);
            $table->index(['status', 'priority']);
            $table->index(['requested_by']);
            $table->index(['approved_by']);
            $table->index(['job_post_id']);
        });

        // HR Requisition Approval Steps table for multi-level approval workflow
        Schema::create('hr_requisition_approval_steps', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('requisition_id')->index()->constrained('hr_requisitions')->onDelete('cascade');
            $table->integer('level');
            $table->foreignId('approver_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('approver_role')->nullable();
            $table->string('status')->default('pending'); // pending, approved, rejected, delegated, skipped
            $table->text('comments')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('delegated_to')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('delegated_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['requisition_id', 'level']);
            $table->index(['status']);
            $table->index(['approver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_requisition_approval_steps');
        Schema::dropIfExists('hr_requisitions');
    }
};