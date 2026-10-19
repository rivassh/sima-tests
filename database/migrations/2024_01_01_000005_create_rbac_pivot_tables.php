<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rbac_permission_user', function (Blueprint $table) {
            $table->foreignId('rbac_user_id')->constrained('rbac_users')->onDelete('cascade');
            $table->foreignId('rbac_permission_id')->constrained('rbac_permissions')->onDelete('cascade');
            $table->primary(['rbac_user_id', 'rbac_permission_id']);
        });

        Schema::create('rbac_role_user', function (Blueprint $table) {
            $table->foreignId('rbac_user_id')->constrained('rbac_users')->onDelete('cascade');
            $table->foreignId('rbac_role_id')->constrained('rbac_roles')->onDelete('cascade');
            $table->primary(['rbac_user_id', 'rbac_role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbac_role_user');
        Schema::dropIfExists('rbac_permission_user');
    }
};