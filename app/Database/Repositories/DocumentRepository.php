<?php

namespace App\Database\Repositories;

use App\Database\Models\Document;

/**
 * Repository interface for document persistence operations.
 *
 * Provides a clean abstraction for CRUD operations on Document entities.
 * Implementations can use Eloquent, Database, or any storage backend.
 *
 * @package App\Database\Repositories
 */
interface DocumentRepository
{
    /**
     * Save a document and return its ID.
     *
     * @param Document $document
     * @return string Document ID
     */
    public function save(Document $document): string;

    /**
     * Find a document by ID.
     *
     * @param string $id Document ID
     * @return Document|null
     */
    public function findById(string $id): ?Document;

    /**
     * Find documents by SHA-256 hash.
     *
     * @param string $hash SHA-256 hash
     * @return Document|null
     */
    public function findByHash(string $hash): ?Document;

    /**
     * Find documents by status.
     *
     * @param string $status
     * @return Document[]
     */
    public function findByStatus(string $status): array;

    /**
     * Update document status.
     *
     * @param string $id
     * @param string $status
     * @return void
     */
    public function updateStatus(string $id, string $status): void;

    /**
     * Delete a document (soft delete).
     *
     * @param string $id
     * @return bool
     */
    public function delete(string $id): bool;

    /**
     * Count documents by status.
     *
     * @param string|null $status
     * @return int
     */
    public function count(?string $status = null): int;
}