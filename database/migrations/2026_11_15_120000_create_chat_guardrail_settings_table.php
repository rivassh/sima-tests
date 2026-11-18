<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_guardrail_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique()->comment('Guardrail setting key, e.g. pii_enabled, injection_enabled, toxicity_enabled, language_enabled, faq_enabled, cost_guard_enabled');
            $table->boolean('is_enabled')->default(true)->comment('Whether this guardrail check is active');
            $table->json('rules_json')->nullable()->comment('Additional rule configuration (e.g. regex overrides, whitelists)');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('key');
            $table->index('is_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_guardrail_settings');
    }
};
