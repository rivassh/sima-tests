<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_assignments', function (Blueprint $table) {
            $table->timestamp('email_sent_at')->nullable()->after('due_date');
            $table->index('email_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('form_assignments', function (Blueprint $table) {
            $table->dropIndex(['email_sent_at']);
            $table->dropColumn('email_sent_at');
        });
    }
};
