<?php

namespace App\Services\Storage;

use App\Services\Normalization\PersianDataNormalizer;
use SplFileInfo;
use Symfony\Component\Mime\MimeTypes;

/**
 * Local filesystem storage implementation.
 *
 * Stores files on the local disk with configurable base path.
 * Supports automatic directory creation and Persian filename normalization.
 *
 * @package App\Services\Storage
 */
class LocalStorageService implements StorageServiceInterface
{
    /** @var string Base directory for stored files */
    protected string $basePath;

    /** @var MimeTypes MIME type detector */
    protected MimeTypes $mimeTypes;

    /** @var bool Whether to normalize Persian filenames */
    protected bool $normalizePersianNames;

    /**
     * Constructor.
     *
     * @param string $basePath Base storage directory (e.g., storage/app/documents)
     * @param bool $normalizePersianNames Whether to normalize Persian filenames
     */
    public function __construct(string $basePath, bool $normalizePersianNames = true)
    {
        $this->basePath = rtrim($basePath, '/');
        $this->mimeTypes = new MimeTypes();
        $this->normalizePersianNames = $normalizePersianNames;

        if (!is_dir($this->basePath)) {
            mkdir($this->basePath, 0755, true);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function upload(string $localPath, string $storagePath, array $options = []): string
    {
        $fullStoragePath = $this->resolvePath($storagePath);

        // Ensure directory exists
        $dir = dirname($fullStoragePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Copy file to storage
        if (!copy($localPath, $fullStoragePath)) {
            throw new \RuntimeException("Failed to copy file from {$localPath} to {$fullStoragePath}");
        }

        // Set permissions if specified
        if (isset($options['permissions'])) {
            chmod($fullStoragePath, $options['permissions']);
        }

        return $storagePath;
    }

    /**
     * {@inheritdoc}
     */
    public function download(string $storagePath, string $localPath): bool
    {
        $fullStoragePath = $this->resolvePath($storagePath);

        if (!is_file($fullStoragePath)) {
            return false;
        }

        $dir = dirname($localPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return copy($fullStoragePath, $localPath);
    }

    /**
     * {@inheritdoc}
     */
    public function exists(string $storagePath): bool
    {
        return is_file($this->resolvePath($storagePath));
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $storagePath): bool
    {
        $fullStoragePath = $this->resolvePath($storagePath);

        if (!is_file($fullStoragePath)) {
            return false;
        }

        return unlink($fullStoragePath);
    }

    /**
     * {@inheritdoc}
     */
    public function getSize(string $storagePath): int
    {
        $fullStoragePath = $this->resolvePath($storagePath);

        if (!is_file($fullStoragePath)) {
            throw new \RuntimeException("File not found: {$storagePath}");
        }

        return filesize($fullStoragePath);
    }

    /**
     * {@inheritdoc}
     */
    public function getMimeType(string $storagePath): string
    {
        $fullStoragePath = $this->resolvePath($storagePath);

        if (!is_file($fullStoragePath)) {
            throw new \RuntimeException("File not found: {$storagePath}");
        }

        $mimeType = mime_content_type($fullStoragePath);
        if ($mimeType === false) {
            // Fallback to extension-based detection
            $ext = pathinfo($fullStoragePath, PATHINFO_EXTENSION);
            $mimeType = $this->mimeTypes->getMimeTypes($ext)[0] ?? 'application/octet-stream';
        }

        return $mimeType;
    }

    /**
     * Get the full filesystem path for a storage path.
     *
     * @param string $storagePath Relative path within storage
     * @return string Absolute filesystem path
     */
    public function resolvePath(string $storagePath): string
    {
        return $this->basePath . '/' . ltrim($storagePath, '/');
    }

    /**
     * Get the public URL for a storage path (if publicly accessible).
     *
     * @param string $storagePath
     * @param string|null $baseUrl Optional base URL for public access
     * @return string|null URL or null if not publicly accessible
     */
    public function getPublicUrl(string $storagePath, ?string $baseUrl = null): ?string
    {
        if ($baseUrl === null) {
            return null;
        }

        return rtrim($baseUrl, '/') . '/' . ltrim($storagePath, '/');
    }

    /**
     * Generate a unique storage path for a file.
     *
     * Uses UUID + normalized original filename for uniqueness.
     *
     * @param string $originalFilename Original filename
     * @param string $category Category prefix (e.g., 'resumes', 'documents')
     * @return string Unique storage path
     */
    public function generateStoragePath(string $originalFilename, string $category = 'documents'): string
    {
        $uuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );

        $ext = pathinfo($originalFilename, PATHINFO_EXTENSION);
        $baseName = pathinfo($originalFilename, PATHINFO_FILENAME);

        if ($this->normalizePersianNames) {
            $baseName = PersianDataNormalizer::normalizeText($baseName);
            $baseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName);
        }

        $dateDir = date('Y/m/d');

        return "{$category}/{$dateDir}/{$uuid}_{$baseName}.{$ext}";
    }
}