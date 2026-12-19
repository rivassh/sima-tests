<?php

namespace App\Services\Security;

/**
 * SHA-256 file deduplication service.
 *
 * Provides deterministic file deduplication based on content hashing.
 * Two files with identical content will produce the same hash,
 * enabling instant duplicate detection without full file comparison.
 *
 * @package App\Services\Security
 */
class DeduplicationService
{
    /** @var int Block size for file hashing (1MB) */
    protected const CHUNK_SIZE = 1048576;

    /** @var array<string, string> In-memory cache of hashes */
    protected array $hashCache = [];

    /**
     * Calculate the SHA-256 hash of a file.
     *
     * Uses chunked reading to handle large files efficiently.
     *
     * @param string $filePath Path to the file
     * @return string The SHA-256 hash (64 character hex string)
     * @throws \RuntimeException If the file cannot be read
     */
    public function calculateHash(string $filePath): string
    {
        $realPath = realpath($filePath);
        if ($realPath === false) {
            throw new \RuntimeException("File not found: {$filePath}");
        }

        // Check cache first
        $cacheKey = $realPath . ':' . filemtime($realPath) . ':' . filesize($realPath);
        if (isset($this->hashCache[$cacheKey])) {
            return $this->hashCache[$cacheKey];
        }

        $hashContext = hash_init('sha256');

        $handle = fopen($realPath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open file: {$filePath}");
        }

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, self::CHUNK_SIZE);
                if ($chunk === false) {
                    throw new \RuntimeException("Error reading file: {$filePath}");
                }
                hash_update($hashContext, $chunk);
            }
        } finally {
            fclose($handle);
        }

        $hash = hash_final($hashContext);

        $this->hashCache[$cacheKey] = $hash;

        return $hash;
    }

    /**
     * Check if a hash already exists (duplicate detection).
     *
     * @param string $hash The hash to check
     * @param array<string, mixed>|null $existingHashes Array of existing hashes to check against
     * @return bool True if the hash exists (duplicate found)
     */
    public function isDuplicate(string $hash, ?array $existingHashes = null): bool
    {
        if ($existingHashes === null) {
            // Check if this hash is in the local cache
            return isset(array_flip($this->hashCache)[$hash]);
        }

        return in_array($hash, $existingHashes, true);
    }

    /**
     * Calculate hash and check for duplicates in one operation.
     *
     * @param string $filePath Path to the file
     * @param array<string, mixed>|null $existingHashes Array of existing hashes
     * @return array{hash: string, is_duplicate: bool}
     */
    public function checkFile(string $filePath, ?array $existingHashes = null): array
    {
        $hash = $this->calculateHash($filePath);
        $isDuplicate = $this->isDuplicate($hash, $existingHashes);

        return [
            'hash' => $hash,
            'is_duplicate' => $isDuplicate,
        ];
    }

    /**
     * Clear the in-memory hash cache.
     */
    public function clearCache(): void
    {
        $this->hashCache = [];
    }

    /**
     * Get the cache size.
     *
     * @return int Number of cached hashes
     */
    public function getCacheSize(): int
    {
        return count($this->hashCache);
    }
}