<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('form_assignment_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('form_data')->nullable();
            $table->json('checklist_responses')->nullable();
            $table->string('status')->default('draft'); // draft, submitted, reviewed, approved, rejected
            $table->json('reviewer_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('form_assignment_id')->references('id')->on('form_assignments')->cascadeOnDelete();
            $table->unique(['form_assignment_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
    }
};
