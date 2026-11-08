<?php

namespace App\Services\Validation;

use Symfony\Component\Mime\MimeTypes;

/**
 * MIME type validator for secure file uploads.
 *
 * Validates that uploaded files have acceptable MIME types
 * and prevents file type spoofing through content inspection.
 *
 * @package App\Services\Validation
 */
class MimeTypeValidator
{
    /** @var array<string, array<string>> Allowed MIME types by category */
    protected array $allowedTypes = [
        'document' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.oasis.opendocument.text',
            'text/plain',
            'text/rtf',
            'application/vnd.oasis.opendocument.spreadsheet',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.oasis.opendocument.presentation',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ],
        'image' => [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/svg+xml',
            'image/tiff',
        ],
        'archive' => [
            'application/zip',
            'application/x-rar-compressed',
            'application/x-7z-compressed',
            'application/x-tar',
            'application/gzip',
        ],
        'video' => [
            'video/mp4',
            'video/quicktime',
            'video/x-msvideo',
            'video/x-ms-wmv',
            'video/webm',
        ],
    ];

    /** @var bool Whether to check actual content or rely on extension */
    protected bool $strictValidation = true;

    /** @var MimeTypes MIME type detector for content analysis */
    protected MimeTypes $mimeTypes;

    /**
     * Constructor.
     *
     * @param bool $strictValidation Whether to validate file content (not just extension)
     */
    public function __construct(bool $strictValidation = true)
    {
        $this->strictValidation = $strictValidation;
        $this->mimeTypes = new MimeTypes();
    }

    /**
     * Validate a file's MIME type.
     *
     * @param string $filePath Path to the file to validate
     * @param string $category   Category of allowed types (document, image, etc.)
     * @return bool True if valid
     */
    public function isValid(string $filePath, string $category = 'document'): bool
    {
        if (!is_file($filePath)) {
            return false;
        }

        $allowed = $this->allowedTypes[$category] ?? [];

        if (empty($allowed)) {
            throw new \InvalidArgumentException("Unknown category: {$category}");
        }

        if ($this->strictValidation) {
            $mimeType = mime_content_type($filePath);
            if ($mimeType === false) {
                // Fallback to extension-based detection
                $ext = pathinfo($filePath, PATHINFO_EXTENSION);
                $possibleTypes = $this->mimeTypes->getMimeTypes($ext);
                $mimeType = $possibleTypes[0] ?? 'application/octet-stream';
            }

            return in_array($mimeType, $allowed, true);
        } else {
            // Extension-only validation (less secure)
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            return $this->isValidExtension($ext, $allowed);
        }
    }

    /**
     * Check if a MIME type is in the allowed list.
     *
     * @param string $mimeType MIME type to check
     * @param string $category Category to check against
     * @return bool True if allowed
     */
    public function isMimeTypeAllowed(string $mimeType, string $category = 'document'): bool
    {
        $allowed = $this->allowedTypes[$category] ?? [];
        return in_array($mimeType, $allowed, true);
    }

    /**
     * Get all allowed MIME types for a category.
     *
     * @param string $category
     * @return string[] Array of allowed MIME types
     */
    public function getAllowedTypes(string $category = 'document'): array
    {
        return $this->allowedTypes[$category] ?? [];
    }

    /**
     * Add custom allowed MIME types.
     *
     * @param string $category
     * @param string|array<string> $types MIME type(s) to add
     */
    public function addAllowedTypes(string $category, string|array $types): void
    {
        if (!is_array($types)) {
            $types = [$types];
        }

        if (!isset($this->allowedTypes[$category])) {
            $this->allowedTypes[$category] = [];
        }

        $this->allowedTypes[$category] = array_merge(
            $this->allowedTypes[$category],
            $types
        );
    }

    /**
     * Set strict validation mode.
     *
     * @param bool $strict
     */
    public function setStrictValidation(bool $strict): void
    {
        $this->strictValidation = $strict;
    }

    /**
     * Check if a file extension is valid for a category.
     *
     * @param string $extension File extension (without dot)
     * @param array<string> $allowedTypes Allowed MIME types
     * @return bool True if extension maps to allowed type
     */
    protected function isValidExtension(string $extension, array $allowedTypes): bool
    {
        // Get all extensions that map to allowed MIME types
        $validExtensions = [];
        foreach ($allowedTypes as $mimeType) {
            $extensions = $this->mimeTypes->getExtensions($mimeType);
            $validExtensions = array_merge($validExtensions, $extensions);
        }

        return in_array(strtolower($extension), $validExtensions, true);
    }
}