<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The `users` table was created without the HR columns that the HR module's
        // User model assumes (department_id, manager_id, hire_date, employment_type,
        // status). The pivot `department_user` exists, but the controller and model
        // query `users.department_id` directly, so every HR endpoint fataled with
        // "column users.department_id does not exist".
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->foreignId('manager_id')->nullable()->constrained('users')->onDelete('set null');
            $table->date('hire_date')->nullable();
            $table->string('employment_type', 32)->nullable();
            $table->string('status', 32)->nullable()->default('active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['department_id']);
            $table->dropForeign(['manager_id']);
            $table->dropColumn(['department_id', 'manager_id', 'hire_date', 'employment_type', 'status']);
        });
    }
};