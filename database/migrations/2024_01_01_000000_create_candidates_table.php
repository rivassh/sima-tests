<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('external_id')->unique()->index();
            $table->string('source')->index();
            $table->string('full_name')->index();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('location')->nullable();
            $table->string('status')->default('applied')->index();
            $table->integer('experience_years')->default(0);
            $table->string('expected_salary')->nullable();
            $table->string('currency')->default('IRR');
            $table->jsonb('skills')->nullable();
            $table->string('employment_type')->nullable();
            $table->string('education_level')->nullable();
            $table->string('source_url')->nullable();
            $table->string('hash')->nullable()->index();
            $table->jsonb('raw_profile')->nullable();
            $table->uuid('document_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidates');
    }
};