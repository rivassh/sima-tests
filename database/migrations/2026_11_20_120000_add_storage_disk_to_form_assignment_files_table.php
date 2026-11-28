<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_assignment_files', function (Blueprint $table) {
            $table->string('storage_disk')->default('local')->after('file_path');
        });
    }

    public function down(): void
    {
        Schema::table('form_assignment_files', function (Blueprint $table) {
            $table->dropColumn('storage_disk');
        });
    }
};
