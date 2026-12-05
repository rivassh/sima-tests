<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            // Per-topic guardrail overrides (merged with global settings)
            $table->json('guardrail_config')->nullable()->after('prompt_classifier_slug');

            // Guardrail rules per topic (separate from boolean enable/disable)
            $table->json('guardrail_rules')->nullable()->after('guardrail_config');

            // Chat actions panel config (the ⋯ menu)
            $table->json('chat_actions_config')->nullable()->after('guardrail_rules');

            // Plugin metadata
            $table->string('source')->default('admin')->after('chat_actions_config'); // 'admin', 'composer', 'json_upload'
            $table->string('package_name')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->dropColumn([
                'guardrail_config',
                'guardrail_rules',
                'chat_actions_config',
                'source',
                'package_name',
            ]);
        });
    }
};