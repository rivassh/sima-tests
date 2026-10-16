<?php

namespace App\Services\Storage;

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

/**
 * AWS S3 storage implementation.
 *
 * Stores files in an S3 bucket with support for presigned URLs,
 * multipart uploads, and server-side encryption.
 *
 * @package App\Services\Storage
 */
class S3StorageService implements StorageServiceInterface
{
    /** @var S3Client S3 client instance */
    protected S3Client $client;

    /** @var string S3 bucket name */
    protected string $bucket;

    /** @var string Base path prefix within bucket */
    protected string $basePath;

    /** @var bool Whether to use server-side encryption */
    protected bool $useEncryption;

    /**
     * Constructor.
     *
     * @param string $bucket Bucket name
     * @param string $region AWS region
     * @param string $key AWS access key ID
     * @param string $secret AWS secret access key
     * @param string $basePath Base path prefix within bucket
     * @param bool $useEncryption Enable server-side encryption
     * @param array<string, mixed> $options Additional S3 client options
     */
    public function __construct(
        string $bucket,
        string $region,
        string $key,
        string $secret,
        string $basePath = 'documents',
        bool $useEncryption = true,
        array $options = []
    ) {
        $this->bucket = $bucket;
        $this->basePath = rtrim($basePath, '/');
        $this->useEncryption = $useEncryption;

        $this->client = new S3Client(array_merge([
            'region' => $region,
            'version' => 'latest',
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
        ], $options));
    }

    /**
     * {@inheritdoc}
     */
    public function upload(string $localPath, string $storagePath, array $options = []): string
    {
        $key = $this->getObjectKey($storagePath);
        $file = new SplFileInfo($localPath);

        try {
            $putParams = [
                'Bucket' => $this->bucket,
                'Key' => $key,
                'SourceFile' => $localPath,
                'ContentType' => $options['content_type'] ?? mime_content_type($localPath),
            ];

            if ($this->useEncryption) {
                $putParams['ServerSideEncryption'] = 'AES256';
            }

            if (isset($options['metadata'])) {
                $putParams['Metadata'] = $options['metadata'];
            }

            if (isset($options['acl'])) {
                $putParams['ACL'] = $options['acl'];
            } else {
                $putParams['ACL'] = 'private';
            }

            $this->client->putObject($putParams);

            return $storagePath;
        } catch (AwsException $e) {
            throw new \RuntimeException("S3 upload failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function download(string $storagePath, string $localPath): bool
    {
        $key = $this->getObjectKey($storagePath);
        $dir = dirname($localPath);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        try {
            $this->client->getObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'SaveAs' => $localPath,
            ]);

            return true;
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() === 'NoSuchKey') {
                return false;
            }
            throw new \RuntimeException("S3 download failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function exists(string $storagePath): bool
    {
        $key = $this->getObjectKey($storagePath);

        try {
            $this->client->headObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
            return true;
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() === 'NotFound' || $e->getAwsErrorCode() === 'NoSuchKey') {
                return false;
            }
            throw new \RuntimeException("S3 headObject failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $storagePath): bool
    {
        $key = $this->getObjectKey($storagePath);

        try {
            $this->client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
            return true;
        } catch (AwsException $e) {
            throw new \RuntimeException("S3 delete failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getSize(string $storagePath): int
    {
        $key = $this->getObjectKey($storagePath);

        try {
            $result = $this->client->headObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
            return (int)($result['ContentLength'] ?? 0);
        } catch (AwsException $e) {
            throw new \RuntimeException("S3 getSize failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getMimeType(string $storagePath): string
    {
        $key = $this->getObjectKey($storagePath);

        try {
            $result = $this->client->headObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
            return $result['ContentType'] ?? 'application/octet-stream';
        } catch (AwsException $e) {
            throw new \RuntimeException("S3 getMimeType failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * Generate a presigned URL for temporary access.
     *
     * @param string $storagePath
     * @param int $expiration Expiration in seconds (default: 1 hour)
     * @return string Presigned URL
     */
    public function getPresignedUrl(string $storagePath, int $expiration = 3600): string
    {
        $key = $this->getObjectKey($storagePath);

        $cmd = $this->client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);

        $request = $this->client->createPresignedRequest($cmd, '+' . $expiration . ' seconds');

        return (string)$request->getUri();
    }

    /**
     * Get the full S3 object key.
     *
     * @param string $storagePath Relative path within storage
     * @return string Full S3 object key
     */
    protected function getObjectKey(string $storagePath): string
    {
        return $this->basePath . '/' . ltrim($storagePath, '/');
    }
}