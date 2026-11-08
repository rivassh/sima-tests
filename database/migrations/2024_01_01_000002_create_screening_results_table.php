<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('screening_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('job_id')->nullable()->index();
            $table->string('source')->index();
            $table->string('external_id')->index();
            $table->string('full_name')->nullable();
            $table->string('candidate_id')->nullable();
            $table->string('assessment_id')->nullable();
            $table->jsonb('result_data')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screening_results');
    }
};
