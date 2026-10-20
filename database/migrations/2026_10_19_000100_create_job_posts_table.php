<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->nullable()->unique();
            $table->string('source');
            $table->string('title');
            $table->string('company')->nullable();
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->json('skills')->nullable();
            $table->integer('experience_years')->nullable();
            $table->string('employment_type')->nullable();
            $table->enum('status', ['active', 'closed', 'draft'])->default('active');
            $table->timestamp('published_at')->nullable();
            $table->json('acl_roles')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_posts');
    }
};
