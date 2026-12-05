<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnel_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('submission_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->string('category_key');
            $table->string('subitem_key')->nullable();
            $table->string('original_filename');
            $table->string('storage_disk')->default('personnel_documents');
            $table->string('storage_path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('checksum', 64)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_hr_only')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('submission_id')->references('id')->on('form_submissions')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index('submission_id');
            $table->index(['category_key', 'subitem_key']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personnel_documents');
    }
};