<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('candidate_assessments');
        
        Schema::create('candidate_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained()->onDelete('cascade');
            $table->string('job_title');
            $table->decimal('technical_score', 4, 2);
            $table->decimal('cultural_score', 4, 2);
            $table->decimal('overall_score', 4, 2);
            $table->jsonb('reasoning')->nullable();
            $table->boolean('shortlisted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_assessments');
    }
};