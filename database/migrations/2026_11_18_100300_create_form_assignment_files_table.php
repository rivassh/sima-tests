<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_assignment_files', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('submission_id');
            $table->string('checklist_item_key');
            $table->string('file_path');
            $table->string('original_filename');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('mime_type')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->foreign('submission_id')->references('id')->on('form_submissions')->cascadeOnDelete();
            $table->index(['submission_id', 'checklist_item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_assignment_files');
    }
};
