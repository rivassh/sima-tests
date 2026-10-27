<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Departments table
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('departments')->onDelete('cascade');
            $table->foreignId('manager_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('location')->nullable();
            $table->decimal('budget', 15, 2)->nullable();
            $table->integer('headcount')->default(0);
            $table->string('type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index(['parent_id', 'manager_id']);
        });

        // Department-User pivot (many-to-many)
        Schema::create('department_user', function (Blueprint $table) {
            $table->foreignId('department_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->primary(['department_id', 'user_id']);
            $table->dateTime('joined_at')->useCurrent();
            $table->dateTime('left_at')->nullable();
            $table->string('role_in_dept')->nullable(); // e.g., 'member', 'lead', 'liaison'
        });

        // Employee documents table
        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('users')->onDelete('cascade');
            $table->string('document_type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_path');
            $table->integer('file_size')->nullable();
            $table->string('mime_type');
            $table->boolean('is_public')->default(false);
            $table->string('access_level')->default('private');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index(['employee_id', 'document_type']);
            $table->index(['expires_at']);
        });

        // Organizational chart cache (for performance)
        Schema::create('organizational_chart_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->json('chart_data'); // Full org chart as JSON
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamp('expires_at');
            $table->unique('user_id');
            
            $table->index(['expires_at']);
        });

        // Department budget history
        Schema::create('department_budget_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->onDelete('cascade');
            $table->decimal('amount', 15, 2);
            $table->date('effective_date');
            $table->string('changed_by')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            
            $table->index(['department_id', 'effective_date']);
        });

        // Employee transfer history
        Schema::create('employee_transfer_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->date('transfer_date');
            $table->string('transfer_type'); // promotion, lateral, demotion
            $table->text('reason')->nullable();
            $table->timestamps();
            
            $table->index(['employee_id', 'transfer_date']);
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists([
            'employee_transfer_history',
            'department_budget_history',
            'organizational_chart_cache',
            'employee_documents',
            'department_user',
            'departments',
        ]);
        Schema::enableForeignKeyConstraints();
    }
};