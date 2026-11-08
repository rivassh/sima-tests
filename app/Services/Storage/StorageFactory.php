<?php

namespace App\Services\Storage;

/**
 * Factory for creating storage service instances.
 *
 * Creates the appropriate storage backend based on configuration.
 *
 * @package App\Services\Storage
 */
class StorageFactory
{
    /** @var string Default storage driver */
    protected const DEFAULT_DRIVER = 'local';

    /**
     * Create a storage service instance.
     *
     * @param array<string, mixed> $config Storage configuration
     * @return StorageServiceInterface
     */
    public static function create(array $config = []): StorageServiceInterface
    {
        $driver = $config['driver'] ?? self::DEFAULT_DRIVER;

        return match ($driver) {
            'local' => self::createLocal($config),
            's3' => self::createS3($config),
            default => throw new \InvalidArgumentException("Unknown storage driver: {$driver}"),
        };
    }

    /**
     * Create a local storage service.
     *
     * @param array<string, mixed> $config
     * @return LocalStorageService
     */
    protected static function createLocal(array $config): LocalStorageService
    {
        $basePath = $config['local']['path'] ?? storage_path('app/documents');
        $normalize = $config['local']['normalize_persian'] ?? true;

        return new LocalStorageService($basePath, $normalize);
    }

    /**
     * Create an S3 storage service.
     *
     * @param array<string, mixed> $config
     * @return S3StorageService
     */
    protected static function createS3(array $config): S3StorageService
    {
        $s3Config = $config['s3'] ?? [];

        return new S3StorageService(
            bucket: $s3Config['bucket'] ?? '',
            region: $s3Config['region'] ?? 'us-east-1',
            key: $s3Config['key'] ?? '',
            secret: $s3Config['secret'] ?? '',
            basePath: $s3Config['path'] ?? 'documents',
            useEncryption: $s3Config['encryption'] ?? true,
            options: $s3Config['options'] ?? []
        );
    }
}