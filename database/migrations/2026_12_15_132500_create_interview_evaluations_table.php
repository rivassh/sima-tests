<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('interview_id')
                ->constrained('interviews')
                ->cascadeOnDelete();
            $table->foreignUuid('interviewer_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->integer('overall_rating')->unsigned()->index();
            $table->integer('technical_rating')->unsigned()->nullable();
            $table->integer('communication_rating')->unsigned()->nullable();
            $table->integer('culture_fit_rating')->unsigned()->nullable();
            $table->text('strengths')->nullable();
            $table->text('concerns')->nullable();
            $table->text('recommendation')->nullable();
            $table->enum('hire_decision', ['hire', 'no_hire', 'maybe'])->nullable();
            $table->timestamps();

            $table->unique(['interview_id', 'interviewer_id']);
            $table->index('hire_decision');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_evaluations');
    }
};
