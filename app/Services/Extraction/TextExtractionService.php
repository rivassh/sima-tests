<?php

namespace App\Services\Extraction;

/**
 * Text extraction service for various document formats.
 *
 * Extracts plain text content from documents for indexing and search.
 * Supports PDF, DOCX, ODT, TXT, RTF, and other common formats.
 *
 * @package App\Services\Extraction
 */
class TextExtractionService
{
    /** @var bool Whether OCR is available for image-based PDFs */
    protected bool $ocrAvailable = false;

    /** @var int Maximum file size to process (in bytes) */
    protected int $maxFileSize = 10 * 1024 * 1024; // 10MB default

    /**
     * Constructor.
     *
     * @param bool $ocrAvailable Whether OCR extensions are available
     * @param int $maxFileSize Maximum file size to process
     */
    public function __construct(bool $ocrAvailable = false, int $maxFileSize = 10 * 1024 * 1024)
    {
        $this->ocrAvailable = $ocrAvailable;
        $this->maxFileSize = $maxFileSize;
    }

    /**
     * Extract text from a document file.
     *
     * @param string $filePath Path to the document file
     * @param string|null $mimeType Optional MIME type (if known)
     * @return string Extracted text content
     * @throws \RuntimeException If extraction fails
     * @throws \LengthException If file is too large
     */
    public function extract(string $filePath, ?string $mimeType = null): string
    {
        if (!is_file($filePath)) {
            throw new \RuntimeException("File not found: {$filePath}");
        }

        $size = filesize($filePath);
        if ($size > $this->maxFileSize) {
            throw new \LengthException("File too large: {$size} bytes (max: {$this->maxFileSize})");
        }

        if ($mimeType === null) {
            $mimeType = mime_content_type($filePath);
            if ($mimeType === false) {
                throw new \RuntimeException("Cannot determine MIME type for file: {$filePath}");
            }
        }

        return match (true) {
            str_contains($mimeType, 'pdf') => $this->extractPdf($filePath),
            str_contains($mimeType, 'msword') || str_contains($mimeType, 'officedocument.wordprocessingml') => $this->extractDocx($filePath),
            str_contains($mimeType, 'opendocument.text') => $this->extractOdt($filePath),
            str_contains($mimeType, 'richtext') => $this->extractRtf($filePath),
            str_contains($mimeType, 'plain') => $this->extractPlainText($filePath),
            default => throw new \RuntimeException("Unsupported file type for text extraction: {$mimeType}"),
        };
    }

    /**
     * Extract text from a PDF file.
     *
     * @param string $filePath Path to the PDF file
     * @return string Extracted text
     */
    protected function extractPdf(string $filePath): string
    {
        // Try using pdftotext if available (part of poppler-utils)
        if (function_exists('shell_exec') && $this->commandExists('pdftotext')) {
            $text = shell_exec(escapeshellcmd("pdftotext {$filePath} -"));
            if ($text !== null && $text !== '') {
                return trim($text);
            }
        }

        // Fallback: return empty string and log warning
        // In production, you might use a library like smalot/pdfparser
        error_log("Warning: PDF text extraction not fully implemented for {$filePath}");
        return '';
    }

    /**
     * Extract text from a DOCX file.
     *
     * @param string $filePath Path to the DOCX file
     * @return string Extracted text
     */
    protected function extractDocx(string $filePath): string
    {
        if (!class_exists('ZipArchive')) {
            error_log("Warning: ZipArchive not available for DOCX extraction");
            return '';
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException("Cannot open DOCX file as ZIP archive: {$filePath}");
        }

        try {
            // DOCX stores main document in word/document.xml
            if (! $zip->locateName('word/document.xml')) {
                throw new \RuntimeException("Invalid DOCX: word/document.xml not found");
            }

            $xml = $zip->getFromName('word/document.xml');
            $zip->close();

            if ($xml === false) {
                return '';
            }

            // Extract text from XML (simplified - in practice, parse properly)
            $text = strip_tags($xml);
            $text = preg_replace('/\s+/', ' ', $text); // Normalize whitespace
            return trim($text);
        } catch (\Exception $e) {
            $zip->close();
            throw $e;
        }
    }

    /**
     * Extract text from an ODT file.
     *
     * @param string $filePath Path to the ODT file
     * @return string Extracted text
     */
    protected function extractOdt(string $filePath): string
    {
        if (!class_exists('ZipArchive')) {
            error_log("Warning: ZipArchive not available for ODT extraction");
            return '';
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException("Cannot open ODT file as ZIP archive: {$filePath}");
        }

        try {
            // ODT stores content in content.xml
            if (! $zip->locateName('content.xml')) {
                throw new \RuntimeException("Invalid ODT: content.xml not found");
            }

            $xml = $zip->getFromName('content.xml');
            $zip->close();

            if ($xml === false) {
                return '';
            }

            // Extract text from XML
            $text = strip_tags($xml);
            $text = preg_replace('/\s+/', ' ', $text); // Normalize whitespace
            return trim($text);
        } catch (\Exception $e) {
            $zip->close();
            throw $e;
        }
    }

    /**
     * Extract text from an RTF file.
     *
     * @param string $filePath Path to the RTF file
     * @return string Extracted text
     */
    protected function extractRtf(string $filePath): string
    {
        // Simple RTF stripping - removes RTF control words and braces
        $content = file_get_contents($filePath);
        if ($content === false) {
            return '';
        }

        // Remove RTF header and footer
        $content = preg_replace('/{\\*\\\\[^}]+}/', '', $content); // Remove destination groups
        $content = preg_replace('/\\\\[a-zA-Z]+\d*\s?/', '', $content); // Remove control words
        $content = str_replace(['{', '}'], '', $content); // Remove grouping braces
        $content = preg_replace('/\s+/', ' ', $content); // Normalize whitespace

        return trim($content);
    }

    /**
     * Extract text from a plain text file.
     *
     * @param string $filePath Path to the text file
     * @return string File content
     */
    protected function extractPlainText(string $filePath): string
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return '';
        }

        // Normalize line endings and whitespace
        $content = preg_replace('/\r\n?/', "\n", $content); // Normalize line endings
        $content = preg_replace('/\n\s*\n/', "\n\n", $content); // Normalize paragraph breaks
        return trim($content);
    }

    /**
     * Check if a command exists in the system PATH.
     *
     * @param string $command Command name
     * @return bool True if command exists
     */
    protected function commandExists(string $command): bool
    {
        $path = getenv('PATH');
        $paths = explode(PATH_SEPARATOR, $path);

        foreach ($paths as $dir) {
            if (is_file($dir . '/' . $command) && is_executable($dir . '/' . $command)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Set maximum file size for processing.
     *
     * @param int $bytes Maximum size in bytes
     */
    public function setMaxFileSize(int $bytes): void
    {
        $this->maxFileSize = $bytes;
    }

    /**
     * Get maximum file size.
     *
     * @return int Maximum size in bytes
     */
    public function getMaxFileSize(): int
    {
        return $this->maxFileSize;
    }
}