<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->json('collections')->nullable()->after('default_collection');
            $table->json('allowed_tools')->nullable()->after('collections');
            $table->json('examples')->nullable()->after('allowed_tools');
            $table->string('prompt_base_slug')->nullable()->after('examples');
            $table->string('prompt_classifier_slug')->nullable()->after('prompt_base_slug');
        });
    }

    public function down(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->dropColumn(['collections', 'allowed_tools', 'examples', 'prompt_base_slug', 'prompt_classifier_slug']);
        });
    }
};
