<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates')->onDelete('cascade');
            $table->float('technical_score')->nullable();
            $table->float('cultural_score')->nullable();
            $table->text('feedback')->nullable();
            $table->json('interview_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['candidate_id']);
            $table->index(['technical_score', 'cultural_score']);
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('candidate_assessments');
        Schema::enableForeignKeyConstraints();
    }
};