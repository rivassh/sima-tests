<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentChunk extends Model
{
    protected $table = 'document_chunks';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $casts = [
        'metadata' => 'array',
        'embedding' => 'string',
    ];

    public function getEmbeddingAttribute(): ?string
    {
        if ($this->embedding === null || $this->embedding === '') {
            return null;
        }

        return $this->embedding;
    }

    public function setEmbeddingAttribute(?string $value): void
    {
        // pgvector stores the vector as a TEXT literal in Postgres.
        $this->attributes['embedding'] = $value ?? null;
    }
}
