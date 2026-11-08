<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            if (! Schema::hasColumn('departments', 'code')) {
                $table->string('code')->unique()->nullable();
            }
            if (! Schema::hasColumn('departments', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });

        Schema::table('candidate_assessments', function (Blueprint $table) {
            $table->decimal('technical_score', 5, 3)->change();
            $table->decimal('cultural_score', 5, 3)->change();
            $table->decimal('overall_score', 5, 3)->change();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained('users');
            }
        });

        Schema::create('rbac_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role')->nullable();
            $table->string('permission')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbac_permissions');
    }
};
