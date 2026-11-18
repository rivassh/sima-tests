<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a real `candidates.job_post_id` column linking a candidate to the
 * `job_posts` row it applied to.
 *
 * Historically the only link lived inside the `raw_profile` JSON blob
 * (`raw_profile->>'job_post_id'`, written by JobVisionApplicationCrawler).
 * This migration promotes that value to a first-class, indexed column with a
 * foreign key so the kanban board can group candidates per job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->unsignedBigInteger('job_post_id')->nullable()->after('source')->index();
        });

        // Backfill from the JSON blob. The `->>` operator and `::bigint` cast
        // are PostgreSQL-only, so guard by driver: tests run on sqlite and do
        // not need the backfill (candidates are created fresh with the column).
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                "UPDATE candidates
                    SET job_post_id = (raw_profile->>'job_post_id')::bigint
                  WHERE raw_profile->>'job_post_id' ~ '^[0-9]+$'"
            );

            // Drop references to job posts that no longer exist so the FK
            // constraint below cannot fail on orphaned values.
            DB::statement(
                'UPDATE candidates
                    SET job_post_id = NULL
                  WHERE job_post_id IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM job_posts WHERE job_posts.id = candidates.job_post_id)'
            );
        }

        Schema::table('candidates', function (Blueprint $table) {
            $table->foreign('job_post_id')
                ->references('id')
                ->on('job_posts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->dropForeign(['job_post_id']);
            $table->dropColumn('job_post_id');
        });
    }
};