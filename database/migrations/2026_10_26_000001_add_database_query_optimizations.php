<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optimize candidates table with composite indexes for common query patterns
        Schema::table('candidates', function (Blueprint $table) {
            // Composite index for status + created_at (pipeline queries ordered by date)
            $table->index(['status', 'created_at'], 'candidates_status_created_at_index');

            // Composite index for source + status (source distribution queries)
            $table->index(['source', 'status'], 'candidates_source_status_index');

            // Composite index for full_text search on name + email
            $table->index(['full_name', 'email'], 'candidates_name_email_index');

            // Index for skills JSONB (GIN index for PostgreSQL, regular for MySQL)
            // Note: For MySQL, JSON indexes require virtual columns. We'll add a virtual column for common skills.
        });

        // Optimize candidate_assessments table
        Schema::table('candidate_assessments', function (Blueprint $table) {
            // Composite index for shortlisted candidates by candidate_id (shortlist queries)
            $table->index(['shortlisted', 'candidate_id'], 'assessments_shortlisted_candidate_index');

            // Index for candidate_id + timestamp (assessment history queries)
            $table->index(['candidate_id', 'timestamp'], 'assessments_candidate_timestamp_index');
        });

        // Optimize screening_results table
        Schema::table('screening_results', function (Blueprint $table) {
            // Index for job_id + status (job screening status queries)
            $table->index(['job_id', 'status'], 'screening_job_status_index');

            // Index for candidate_id + status (candidate screening history)
            $table->index(['candidate_id', 'status'], 'screening_candidate_status_index');
        });

        // Optimize audit_logs table
        Schema::table('audit_logs', function (Blueprint $table) {
            // Composite index for auditable_id + auditable_type + created_at (entity history)
            $table->index(['auditable_id', 'auditable_type', 'created_at'], 'audit_entity_created_index');

            // Composite index for user_id + created_at (user activity history)
            $table->index(['user_id', 'created_at'], 'audit_user_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->dropIndex('candidates_status_created_at_index');
            $table->dropIndex('candidates_source_status_index');
            $table->dropIndex('candidates_name_email_index');
        });

        Schema::table('candidate_assessments', function (Blueprint $table) {
            $table->dropIndex('assessments_shortlisted_candidate_index');
            $table->dropIndex('assessments_candidate_timestamp_index');
        });

        Schema::table('screening_results', function (Blueprint $table) {
            $table->dropIndex('screening_job_status_index');
            $table->dropIndex('screening_candidate_status_index');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_entity_created_index');
            $table->dropIndex('audit_user_created_index');
        });
    }
};