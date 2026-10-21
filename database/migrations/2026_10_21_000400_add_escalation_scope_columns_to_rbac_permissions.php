<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rbac_permissions', function (Blueprint $table) {
            if (! Schema::hasColumn('rbac_permissions', 'resource_type')) {
                $table->string('resource_type')->nullable();
            }
            if (! Schema::hasColumn('rbac_permissions', 'resource_id')) {
                $table->string('resource_id')->nullable();
            }
            if (! Schema::hasColumn('rbac_permissions', 'expires_at')) {
                $table->timestamp('expires_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('rbac_permissions', function (Blueprint $table) {
            $table->dropColumn(['resource_type', 'resource_id', 'expires_at']);
        });
    }
};
