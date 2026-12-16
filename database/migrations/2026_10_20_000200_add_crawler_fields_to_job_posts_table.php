<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->jsonb('payload')->nullable()->after('description');
            $table->string('content_hash')->nullable()->after('payload');
            $table->integer('application_count')->default(0)->after('content_hash');
        });
    }

    public function down(): void
    {
        Schema::table('job_posts', function (Blueprint $table) {
            $table->dropColumn(['payload', 'content_hash', 'application_count']);
        });
    }
};
