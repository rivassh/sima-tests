<?php

namespace App\Services\Storage;

/**
 * Interface for file storage backends (local, S3, etc.)
 *
 * Provides a unified API for file operations regardless of underlying storage.
 *
 * @package App\Services\Storage
 */
interface StorageServiceInterface
{
    /**
     * Upload a file to storage.
     *
     * @param string $localPath Path to the local file to upload
     * @param string $storagePath Destination path in storage (relative)
     * @param array<string, mixed> $options Optional storage-specific options
     * @return string The full storage path (URL or local path)
     */
    public function upload(string $localPath, string $storagePath, array $options = []): string;

    /**
     * Download a file from storage to a local path.
     *
     * @param string $storagePath Path to the file in storage
     * @param string $localPath   Destination local path
     * @return bool True on success, false on failure
     */
    public function download(string $storagePath, string $localPath): bool;

    /**
     * Check if a file exists in storage.
     *
     * @param string $storagePath Path to the file in storage
     * @return bool True if file exists
     */
    public function exists(string $storagePath): bool;

    /**
     * Delete a file from storage.
     *
     * @param string $storagePath Path to the file in storage
     * @return bool True on success
     */
    public function delete(string $storagePath): bool;

    /**
     * Get file size in bytes.
     *
     * @param string $storagePath Path to the file in storage
     * @return int File size in bytes
     */
    public function getSize(string $storagePath): int;

    /**
     * Get the file's MIME type.
     *
     * @param string $storagePath Path to the file in storage
     * @return string MIME type
     */
    public function getMimeType(string $storagePath): string;
}