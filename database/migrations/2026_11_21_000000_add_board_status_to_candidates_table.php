<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a `board_status` column to the `candidates` table holding the
 * JobVision application-status display label (e.g. "در حال بررسی",
 * "تعین وضعیت نشده").
 *
 * This is intentionally separate from `candidates.status`, which remains the
 * internal 5-value pipeline (applied|reviewed|shortlisted|rejected|hired).
 * The kanban board columns are now derived from `board_status` per job so
 * every candidate is not forced into a single column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->string('board_status', 128)
                ->nullable()
                ->after('status')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->dropColumn('board_status');
        });
    }
};