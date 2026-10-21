<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->text('description')->nullable();
            $table->string('source_type')->default('table');
            $table->string('source_table')->nullable();
            $table->json('text_columns')->nullable();
            $table->json('display_columns')->nullable();
            $table->string('label_column')->nullable();
            $table->string('doc_type')->default('document');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('collection')->index();
            $table->string('source_type')->default('table');
            $table->string('source_id');
            $table->unsignedInteger('chunk_index')->default(0);
            $table->text('content');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['collection', 'source_id', 'chunk_index'], 'document_chunks_source_unique');
        });

        $this->addVectorColumn();
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
        Schema::dropIfExists('collections');
    }

    /**
     * The embedding column is a pgvector type, so it can only be created on
     * PostgreSQL with the `vector` extension available. Every other driver
     * (SQLite in the test suite) skips it; the retrieval layer detects the
     * missing column and falls back to keyword search.
     */
    protected function addVectorColumn(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            $hasExtension = DB::selectOne(
                "SELECT 1 AS ok FROM pg_extension WHERE extname = 'vector'"
            );
        } catch (\Throwable $e) {
            return;
        }

        if (! $hasExtension) {
            return;
        }

        $dimensions = (int) config('chat.embedding.dimensions', 384);

        DB::statement("ALTER TABLE document_chunks ADD COLUMN embedding vector({$dimensions})");

        DB::statement(
            'CREATE INDEX document_chunks_embedding_hnsw ON document_chunks '
            .'USING hnsw (embedding vector_cosine_ops)'
        );
    }
};
