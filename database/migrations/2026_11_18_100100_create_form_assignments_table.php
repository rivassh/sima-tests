<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_assignments', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type'); // structured | checklist | processmaker
            $table->json('form_schema')->nullable();
            $table->json('checklist_items')->nullable();
            $table->string('processmaker_process_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('assigned_to_type'); // user | department | role
            $table->json('assigned_to_ids');
            $table->string('status')->default('active'); // active, archived
            $table->date('due_date')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_date']);
            $table->index(['created_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_assignments');
    }
};
