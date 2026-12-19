<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('candidate_id')
                ->constrained('candidates')
                ->cascadeOnDelete();
            $table->foreignUuid('job_post_id')->nullable()
                ->constrained('job_posts')
                ->nullOnDelete();
            $table->string('offer_number')->unique()->index();
            $table->string('position_title');
            $table->decimal('salary_amount', 12, 2);
            $table->string('currency', 3)->default('IRR');
            $table->enum('employment_type', ['full_time', 'part_time', 'contract', 'internship'])->default('full_time');
            $table->date('start_date')->nullable();
            $table->text('benefits')->nullable();
            $table->text('terms')->nullable();
            $table->enum('status', ['draft', 'sent', 'accepted', 'rejected', 'withdrawn'])->default('draft')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignUuid('created_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['candidate_id', 'status']);
            $table->index('offer_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_offers');
    }
};
