<?php

declare(strict_types=1);

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Rag\DocumentChunker;
use App\Modules\Chat\Repositories\DocumentChunkRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the searchable corpus for every registered collection.
 *
 * Table-backed collections are read row by row from their source table;
 * file-backed collections are read from their source directory. Both are
 * chunked and handed to the DocumentChunkRepository, which embeds them.
 */
class CollectionIndexer
{
    public function __construct(
        protected CollectionRegistryInterface $registry,
        protected DocumentChunker $chunker,
        protected DocumentChunkRepository $chunks
    ) {
    }

    /**
     * Index one collection.
     *
     * @return int The number of chunks written.
     */
    public function index(string $name): int
    {
        $config = $this->registry->get($name);

        if ($config === null) {
            throw new \InvalidArgumentException("Unknown collection: $name");
        }

        $sourceType = (string) ($config['source_type'] ?? 'table');

        $chunks = $sourceType === 'files'
            ? $this->chunksFromFiles($name, $config)
            : $this->chunksFromTable($name, $config);

        return $this->chunks->replaceCollection($name, $chunks);
    }

    /**
     * Index every enabled collection.
     *
     * @return array<string, int> collection name => chunk count.
     */
    public function indexAll(): array
    {
        $result = [];

        foreach ($this->registry->all() as $name => $config) {
            if (($config['enabled'] ?? true) === false) {
                continue;
            }

            try {
                $result[$name] = $this->index($name);
            } catch (\Throwable $e) {
                Log::warning('Collection indexing failed', [
                    'collection' => $name,
                    'error' => $e->getMessage(),
                ]);

                $result[$name] = 0;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<int, array{content: string, metadata: array<string, mixed>}>
     */
    protected function chunksFromTable(string $name, array $config): array
    {
        $table = (string) ($config['source_table'] ?? '');

        if ($table === '' || ! Schema::hasTable($table)) {
            Log::warning('Collection source table missing', [
                'collection' => $name,
                'table' => $table,
            ]);

            return [];
        }

        $textColumns = (array) ($config['text_columns'] ?? []);
        $labelColumn = (string) ($config['label_column'] ?? 'id');
        $docType = (string) ($config['doc_type'] ?? 'document');

        $rows = DB::table($table)->get();

        $chunks = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $parts = [];

            foreach ($textColumns as $column) {
                if (! array_key_exists($column, $row)) {
                    continue;
                }

                $value = $row[$column];

                if (is_array($value)) {
                    $value = implode(', ', array_filter(
                        $value,
                        fn ($v) => is_scalar($v)
                    ));
                }

                $value = trim((string) $value);

                if ($value !== '' && $value !== '[]') {
                    $parts[] = $value;
                }
            }

            $content = implode("\n", $parts);

            if ($content === '') {
                continue;
            }

            $label = (string) ($row[$labelColumn] ?? $row['id'] ?? '');

            foreach ($this->chunker->chunk($content) as $index => $piece) {
                $chunks[] = [
                    'content' => $piece,
                    'metadata' => [
                        'source_type' => $docType,
                        'source_id' => (string) ($row['id'] ?? $label),
                        'chunk_index' => $index,
                        'title' => $label,
                        'collection' => $name,
                    ],
                ];
            }
        }

        return $chunks;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<int, array{content: string, metadata: array<string, mixed>}>
     */
    protected function chunksFromFiles(string $name, array $config): array
    {
        $dir = (string) ($config['source_dir'] ?? '');

        if ($dir === '') {
            return [];
        }

        $path = str_starts_with($dir, '/') ? $dir : base_path($dir);

        if (! File::isDirectory($path)) {
            Log::info('Collection source directory not present', [
                'collection' => $name,
                'path' => $path,
            ]);

            return [];
        }

        $docType = (string) ($config['doc_type'] ?? 'document');
        $chunks = [];

        foreach (File::allFiles($path) as $file) {
            if (! in_array(strtolower($file->getExtension()), ['md', 'markdown', 'txt'], true)) {
                continue;
            }

            $content = File::get($file->getPathname());

            if (trim($content) === '') {
                continue;
            }

            $title = $file->getFilenameWithoutExtension();

            foreach ($this->chunker->chunk($content) as $index => $piece) {
                $chunks[] = [
                    'content' => $piece,
                    'metadata' => [
                        'source_type' => $docType,
                        'source_id' => $file->getRelativePathname(),
                        'chunk_index' => $index,
                        'title' => $title,
                        'collection' => $name,
                    ],
                ];
            }
        }

        return $chunks;
    }
}
