<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->string('pm4_request_id')->nullable()->after('reviewed_at');
            $table->string('pm4_task_id')->nullable()->after('pm4_request_id');
            $table->string('pm4_process_id')->nullable()->after('pm4_task_id');
            $table->string('pm4_sync_status')->default('none')->after('pm4_process_id'); // none, pending, synced, failed
            $table->timestamp('pm4_synced_at')->nullable()->after('pm4_sync_status');
            $table->text('pm4_last_error')->nullable()->after('pm4_synced_at');
            $table->json('submitted_snapshot')->nullable()->after('pm4_last_error');
            $table->json('manifest')->nullable()->after('submitted_snapshot');

            $table->index('pm4_request_id');
            $table->index('pm4_task_id');
            $table->index('pm4_sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->dropIndex(['pm4_request_id']);
            $table->dropIndex(['pm4_task_id']);
            $table->dropIndex(['pm4_sync_status']);
            $table->dropColumn([
                'pm4_request_id',
                'pm4_task_id',
                'pm4_process_id',
                'pm4_sync_status',
                'pm4_synced_at',
                'pm4_last_error',
                'submitted_snapshot',
                'manifest',
            ]);
        });
    }
};