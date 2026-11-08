<?php

namespace App\Services\Ingestion;

use App\Services\Storage\StorageServiceInterface;
use App\Services\Storage\StorageFactory;
use App\Services\Validation\MimeTypeValidator;
use App\Services\Security\DeduplicationService;
use App\Services\Extraction\TextExtractionService;
use App\Database\Models\Document;

/**
 * File ingestion pipeline.
 *
 * Orchestrates the complete file ingestion process:
 * 1. MIME type validation
 * 2. SHA-256 deduplication check
 * 3. Storage upload
 * 4. Text extraction
 * 5. Metadata persistence
 *
 * @package App\Services\Ingestion
 */
class FileIngestionPipeline
{
    /** @var StorageServiceInterface Storage backend */
    protected StorageServiceInterface $storage;

    /** @var MimeTypeValidator MIME validator */
    protected MimeTypeValidator $mimeValidator;

    /** @var DeduplicationService Deduplication service */
    protected DeduplicationService $deduplication;

    /** @var TextExtractionService Text extractor */
    protected TextExtractionService $textExtractor;

    /** @var array<string, mixed> Configuration options */
    protected array $config;

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Pipeline configuration
     */
    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'storage_driver' => 'local',
            'storage_config' => [],
            'allowed_category' => 'document',
            'strict_mime' => true,
            'extract_text' => true,
            'max_file_size' => 10 * 1024 * 1024, // 10MB
        ], $config);

        $this->storage = StorageFactory::create($this->config['storage_config']);
        $this->mimeValidator = new MimeTypeValidator($this->config['strict_mime']);
        $this->deduplication = new DeduplicationService();
        $this->textExtractor = new TextExtractionService(
            ocrAvailable: $this->config['ocr_available'] ?? false,
            maxFileSize: $this->config['max_file_size']
        );
    }

    /**
     * Ingest a file from a local path.
     *
     * @param string $localPath Path to the local file
     * @param string|null $category Category for MIME validation (document, image, etc.)
     * @param array<string, mixed> $metadata Additional metadata
     * @return Document The created document model
     * @throws \RuntimeException If ingestion fails
     * @throws \InvalidArgumentException If validation fails
     */
    public function ingest(string $localPath, ?string $category = null, array $metadata = []): Document
    {
        $category = $category ?? $this->config['allowed_category'];

        // Step 1: Validate MIME type
        if (!$this->mimeValidator->isValid($localPath, $category)) {
            $mimeType = mime_content_type($localPath);
            throw new \InvalidArgumentException(
                "File type not allowed: {$mimeType} for category: {$category}"
            );
        }

        // Step 2: Check for duplicates
        $dedupResult = $this->deduplication->checkFile($localPath);
        if ($dedupResult['is_duplicate']) {
            throw new \RuntimeException(
                "Duplicate file detected (SHA-256: {$dedupResult['hash']})"
            );
        }

        // Step 3: Prepare storage
        $originalFilename = basename($localPath);
        $storagePath = $this->storage->generateStoragePath($originalFilename, $category);
        $mimeType = $this->storage->getMimeType($localPath);
        $sizeBytes = filesize($localPath);

        // Step 4: Upload to storage
        $uploadedPath = $this->storage->upload($localPath, $storagePath);

        // Step 5: Extract text content (if enabled)
        $extractedText = '';
        if ($this->config['extract_text']) {
            try {
                $extractedText = $this->textExtractor->extract($localPath, $mimeType);
            } catch (\Exception $e) {
                // Log but don't fail ingestion if extraction fails
                error_log("Text extraction failed for {$localPath}: {$e->getMessage()}");
            }
        }

        // Step 6: Create Document model
        $document = new Document(
            storagePath: $uploadedPath,
            filename: $originalFilename,
            mimeType: $mimeType,
            sizeBytes: $sizeBytes,
            metadata: array_merge($metadata, [
                'sha256_hash' => $dedupResult['hash'],
                'extracted_text' => $extractedText,
                'ingested_at' => (new \DateTimeImmutable())->format('c'),
            ]),
            sha256Hash: $dedupResult['hash']
        );

        return $document;
    }

    /**
     * Ingest a file from an upload (e.g., $_FILES).
     *
     * @param array<string, mixed> $file Upload file array (from $_FILES)
     * @param string|null $category Category for MIME validation
     * @param array<string, mixed> $metadata Additional metadata
     * @return Document The created document model
     */
    public function ingestUpload(array $file, ?string $category = null, array $metadata = []): Document
    {
        if (!isset($file['tmp_name']) || !is_file($file['tmp_name'])) {
            throw new \InvalidArgumentException("Invalid upload file array");
        }

        return $this->ingest($file['tmp_name'], $category, array_merge($metadata, [
            'original_name' => $file['name'] ?? '',
            'upload_mime_type' => $file['type'] ?? '',
            'upload_error' => $file['error'] ?? 0,
        ]));
    }

    /**
     * Ingest multiple files.
     *
     * @param array<string> $filePaths Array of local file paths
     * @param string|null $category Category for MIME validation
     * @param array<string, mixed> $commonMetadata Metadata to apply to all files
     * @return Document[] Array of created document models
     */
    public function ingestMultiple(array $filePaths, ?string $category = null, array $commonMetadata = []): array
    {
        $documents = [];

        foreach ($filePaths as $path) {
            try {
                $doc = $this->ingest($path, $category, $commonMetadata);
                $documents[] = $doc;
            } catch (\Exception $e) {
                // Log error and continue with other files
                error_log("Failed to ingest {$path}: {$e->getMessage()}");
            }
        }

        return $documents;
    }

    /**
     * Get the storage service.
     *
     * @return StorageServiceInterface
     */
    public function getStorage(): StorageServiceInterface
    {
        return $this->storage;
    }

    /**
     * Get the MIME validator.
     *
     * @return MimeTypeValidator
     */
    public function getMimeValidator(): MimeTypeValidator
    {
        return $this->mimeValidator;
    }

    /**
     * Get the deduplication service.
     *
     * @return DeduplicationService
     */
    public function getDeduplication(): DeduplicationService
    {
        return $this->deduplication;
    }

    /**
     * Get the text extraction service.
     *
     * @return TextExtractionService
     */
    public function getTextExtractor(): TextExtractionService
    {
        return $this->textExtractor;
    }
}