<?php

namespace App\Database\Models;

/**
 * Document model for storing uploaded files and their metadata.
 *
 * Tracks candidate documents, resumes, and other file assets with
 * references to their processed content, metadata, and retrieval paths.
 *
 * @package App\Database\Models
 */
class Document
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_ARCHIVED = 'archived';
    public const STATUS_DELETED = 'deleted';

    /** @var array<DocumentStatus> */
    public const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REVIEWED,
        self::STATUS_ARCHIVED,
        self::STATUS_DELETED,
    ];

    /** @var string|null Primary key - UUID for global uniqueness */
    protected ?string $id;

    /** @var string Path to the stored file (local or S3) */
    protected string $storagePath;

    /** @var string Original filename */
    protected string $filename;

    /** @var string MIME type of the file */
    protected string $mimeType;

    /** @var int Size in bytes */
    protected int $sizeBytes;

    /** @var string Status of the document */
    protected string $status;

    /** @var array<string, mixed> Metadata for search and filtering */
    protected array $metadata;

    /** @var \DateTimeInterface Created timestamp */
    protected \DateTimeInterface $createdAt;

    /** @var \DateTimeInterface Updated timestamp */
    protected \DateTimeInterface $updatedAt;

    /** @var string|null SHA-256 hash of file content for deduplication */
    protected ?string $sha256Hash;

    public function __construct(
        string $storagePath,
        string $filename,
        string $mimeType,
        int $sizeBytes,
        ?string $id = null,
        array $metadata = [],
        \DateTimeInterface $createdAt = null,
        \DateTimeInterface $updatedAt = null,
        string $status = self::STATUS_DRAFT,
        ?string $sha256Hash = null
    ) {
        $this->id = $id ?? $this->generateId();
        $this->storagePath = $storagePath;
        $this->filename = $filename;
        $this->mimeType = $mimeType;
        $this->sizeBytes = $sizeBytes;
        $this->metadata = $metadata;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $updatedAt ?? new \DateTimeImmutable();
        $this->status = $status;
        $this->sha256Hash = $sha256Hash;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function setStoragePath(string $path): void
    {
        $this->storagePath = $path;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException("Invalid status: {$status}. Allowed: " . implode(', ', self::ALLOWED_STATUSES));
        }
        $this->status = $status;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function setMetadata(array $metadata): void
    {
        $this->metadata = $metadata;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function getSha256Hash(): ?string
    {
        return $this->sha256Hash;
    }

    public function setSha256Hash(string $hash): void
    {
        $this->sha256Hash = $hash;
    }

    public function generateId(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    /**
     * Calculate SHA-256 hash of the file content
     *
     * Used for deduplication
     *
     * @return string The SHA-256 hash
     * @throws \RuntimeException If file cannot be read
     */
    public function calculateHash(): string
    {
        $content = file_get_contents($this->storagePath);
        if ($content === false) {
            throw new \RuntimeException("Cannot read file: {$this->storagePath}");
        }
        return hash('sha256', $content);
    }

    /**
     * Compare this document's hash with another
     *
     * @param string $otherHash
     * @return bool True if hashes match
     */
    public function equalsHash(string $otherHash): bool
    {
        return hash_equals($this->getSha256Hash() ?? $this->calculateHash(), $otherHash);
    }

    /**
     * Soft-delete the document (mark as deleted)
     */
    public function softDelete(): void
    {
        $this->status = self::STATUS_DELETED;
        $this->setUpdatedAt(new \DateTimeImmutable());
    }

    /**
     * Get the document as an array for serialization
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'storage_path' => $this->storagePath,
            'filename' => $this->filename,
            'mime_type' => $this->mimeType,
            'size_bytes' => $this->sizeBytes,
            'status' => $this->status,
            'metadata' => $this->metadata,
            'sha256_hash' => $this->sha256Hash,
            'created_at' => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
