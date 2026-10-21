<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retires the two hand-rolled pivot families in favour of the single
 * spatie/laravel-permission pivot set created by
 * 2026_10_21_000500_align_rbac_schema_with_spatie.php.
 *
 * `role_user`, `permission_role` and `permission_user` were the original
 * Laravel-convention pivots; `rbac_role_user` and `rbac_permission_user` were
 * a second, prefixed copy of the same idea. None of them had a single
 * reference outside their own migrations — the application code (hasRole,
 * syncRoles, syncPermissions, can) is written against the Spatie API, and
 * `rbac_permissions` (the temporary-grant table used by the escalation flow)
 * is unrelated to all five and is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('rbac_permission_user');
        Schema::dropIfExists('rbac_role_user');
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_user');
    }

    public function down(): void
    {
        if (! Schema::hasTable('role_user')) {
            Schema::create('role_user', function (Blueprint $table) {
                $table->foreignId('role_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->primary(['role_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('permission_role')) {
            Schema::create('permission_role', function (Blueprint $table) {
                $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
                $table->foreignId('role_id')->constrained()->cascadeOnDelete();
                $table->primary(['permission_id', 'role_id']);
            });
        }

        if (! Schema::hasTable('permission_user')) {
            Schema::create('permission_user', function (Blueprint $table) {
                $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->primary(['permission_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('rbac_role_user')) {
            Schema::create('rbac_role_user', function (Blueprint $table) {
                $table->foreignId('rbac_user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('rbac_role_id')->constrained('roles')->onDelete('cascade');
                $table->primary(['rbac_user_id', 'rbac_role_id']);
            });
        }

        if (! Schema::hasTable('rbac_permission_user')) {
            Schema::create('rbac_permission_user', function (Blueprint $table) {
                $table->foreignId('rbac_user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('rbac_permission_id')->constrained('permissions')->onDelete('cascade');
                $table->primary(['rbac_user_id', 'rbac_permission_id']);
            });
        }
    }
};
