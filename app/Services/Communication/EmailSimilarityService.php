<?php

namespace App\Services\Communication;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Email similarity detection service using SimHash.
 *
 * Detects near-duplicate email content by computing similarity fingerprints.
 * Normalizes email content by removing variable parts (dates, IDs, names, etc.)
 * before comparison.
 *
 * @package App\Services\Communication
 */
class EmailSimilarityService
{
    /** @var int SimHash bit length (64 or 128) */
    protected const HASH_BITS = 64;

    /** @var float Similarity threshold (0.0-1.0). Above this = similar. */
    protected const DEFAULT_THRESHOLD = 0.85;

    /** @var int Cache TTL in seconds (default: 30 days) */
    protected const CACHE_TTL = 2592000;

    /** @var string Cache key prefix */
    protected const CACHE_PREFIX = 'email:similarity:';

/** @var array<string, string> Patterns to normalize in email content */
    protected const NORMALIZATION_PATTERNS = [
        // Persian/English dates
        '/\b\d{4}[\/\-]\d{1,2}[\/\-]\d{1,2}\b/u' => '[DATE]',
        '/\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4}\b/u' => '[DATE]',
        '/\b\d{1,2}\s+(?:ژانویه|فوریه|مارس|آوریل|مه|ژوئن|ژوئیه|اوت|سپتامبر|اکتبر|نوامبر|دسامبر)\s+\d{4}\b/u' => '[DATE]',
        '/\b(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},?\s+\d{4}\b/u' => '[DATE]',
        
        // Persian numbers (U+06F0 to U+06F9)
        '/[\x{06F0}-\x{06F9}]+/u' => '[NUMBER]',
        
        // English numbers (standalone)
        '/\b\d{5,}\b/' => '[NUMBER]',
        
        // Email addresses
        '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/' => '[EMAIL]',
        
        // Phone numbers
        '/\b(?:\+?\d{1,3}[-.\s]?)?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}\b/' => '[PHONE]',
        
        // National IDs (10 digits)
        '/\b\d{10}\b/' => '[NATIONAL_ID]',
        
        // Names (common Persian honorifics + names) - match honorific + up to 4 words
        '/\b(?:آقای|خانم|جناب|سری|دکتر|مهندس|استاد)\s+(?:[\p{L}]+\s+){0,3}[\p{L}]+/u' => '[NAME]',
        '/\bمحترم\b/u' => '[NAME]',
        '/\b(?:Mr|Ms|Mrs|Dr|Prof|Eng)\.?\s+(?:\S+\s+){0,3}\S+/u' => '[NAME]',
        
        // Reference/Tracking numbers - require separator for value
        '/\b(?:پیگیری|ردیف|مرجع|شماره)\s*[:#،]\s*[\p{L}\p{N}\-]+/u' => '[REF]',
        '/\bکد\s*[:#،]\s*[\p{L}\p{N}\-]+/u' => '[REF]',
        '/\b(?:reference|tracking|ticket|ref)\s*[:#]\s*[\p{L}\p{N}\-]+/' => '[REF]',
        
        // Multiple whitespace
        '/\s+/u' => ' ',
    ];

    /** @var array<int, int> Precomputed feature weights for SimHash */
    protected array $featureWeights = [];

    /**
     * Compute SimHash fingerprint for email content.
     *
     * @param string $content Raw email content
     * @param array<string, mixed> $options Options: threshold, includeSubject
     * @return string 64-bit SimHash as hex string
     */
    public function computeFingerprint(string $content, array $options = []): string
    {
        $normalized = $this->normalizeContent($content);
        $features = $this->extractFeatures($normalized);
        
        return $this->simHash($features);
    }

    /**
     * Check if email content is similar to previously sent emails.
     *
     * @param string $content Email content to check
     * @param array<string, mixed> $options Options: threshold, keyPrefix
     * @return array{is_similar: bool, similarity: float, matched_fingerprint: string|null, matched_content: string|null}
     */
    public function checkSimilarity(string $content, array $options = []): array
    {
        $threshold = $options['threshold'] ?? self::DEFAULT_THRESHOLD;
        $keyPrefix = $options['keyPrefix'] ?? self::CACHE_PREFIX;
        
        $fingerprint = $this->computeFingerprint($content);
        $existingFingerprints = $this->getStoredFingerprints($keyPrefix);
        
        $bestMatch = null;
        $bestSimilarity = 0.0;
        
        foreach ($existingFingerprints as $storedPrint => $storedContent) {
            $similarity = $this->calculateSimilarity($fingerprint, $storedPrint);
            
            if ($similarity > $bestSimilarity) {
                $bestSimilarity = $similarity;
                $bestMatch = $storedPrint;
            }
        }
        
        $isSimilar = $bestSimilarity >= $threshold;
        
        return [
            'is_similar' => $isSimilar,
            'similarity' => $bestSimilarity,
            'matched_fingerprint' => $bestMatch,
            'matched_content' => $bestMatch ? ($existingFingerprints[$bestMatch] ?? null) : null,
        ];
    }

    /**
     * Store email fingerprint after sending.
     *
     * @param string $content Email content that was sent
     * @param array<string, mixed> $metadata Optional metadata (recipient, subject, etc.)
     * @return string The stored fingerprint
     */
    public function storeFingerprint(string $content, array $metadata = []): string
    {
        $fingerprint = $this->computeFingerprint($content);
        $key = self::CACHE_PREFIX . $fingerprint;
        
        $payload = [
            'fingerprint' => $fingerprint,
            'content' => $content,
            'metadata' => $metadata,
            'created_at' => now()->toISOString(),
        ];
        
        Cache::put($key, $payload, self::CACHE_TTL);
        
        // Also maintain an index of all fingerprints for faster lookup
        $this->updateFingerprintIndex($fingerprint);
        
        return $fingerprint;
    }

    /**
     * Normalize email content by removing variable parts.
     */
    protected function normalizeContent(string $content): string
    {
        $normalized = $content;
        
        foreach (self::NORMALIZATION_PATTERNS as $pattern => $replacement) {
            $normalized = preg_replace($pattern, $replacement, $normalized);
        }
        
        // Trim and lowercase for consistency
        $normalized = mb_strtolower(trim($normalized), 'UTF-8');
        
        return $normalized;
    }

    /**
     * Extract shingles (n-grams) from normalized content.
     */
    protected function extractFeatures(string $normalized): array
    {
        // Use word-level shingles (trigrams) for better semantic similarity
        $words = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        
        if (count($words) < 3) {
            // For very short content, use character trigrams
            return $this->characterTrigrams($normalized);
        }
        
        $shingles = [];
        for ($i = 0; $i <= count($words) - 3; $i++) {
            $shingles[] = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2];
        }
        
        return $shingles;
    }

    /**
     * Extract character trigrams as fallback.
     */
    protected function characterTrigrams(string $text): array
    {
        $trigrams = [];
        $len = mb_strlen($text, 'UTF-8');
        
        for ($i = 0; $i <= $len - 3; $i++) {
            $trigrams[] = mb_substr($text, $i, 3, 'UTF-8');
        }
        
        return $trigrams;
    }

    /**
     * Compute SimHash from features.
     */
    protected function simHash(array $features): string
    {
        if (empty($features)) {
            return str_repeat('0', self::HASH_BITS / 4);
        }

        $bitSums = array_fill(0, self::HASH_BITS, 0);

        foreach ($features as $feature) {
            $hashHex = $this->hashFeature($feature);
            $hashHex = str_pad(strtolower($hashHex), 16, '0', STR_PAD_LEFT);

            for ($i = 0; $i < self::HASH_BITS; $i++) {
                $nibbleIndex = 15 - intdiv($i, 4);
                $bitInNibble = $i % 4;
                $bit = (hexdec($hashHex[$nibbleIndex]) >> $bitInNibble) & 1;
                $bitSums[$i] += $bit ? 1 : -1;
            }
        }

        $fpHex = '';
        for ($ni = 0; $ni < 16; $ni++) {
            $val = 0;
            for ($bj = 0; $bj < 4; $bj++) {
                $bitPos = 63 - ($ni * 4 + $bj);
                if (($bitSums[$bitPos] ?? 0) > 0) {
                    $val |= (1 << (3 - $bj));
                }
            }
            $fpHex .= dechex($val);
        }

        return str_pad($fpHex, self::HASH_BITS / 4, '0', STR_PAD_LEFT);
    }

    /**
     * Hash a feature to 64-bit hex string.
     */
    protected function hashFeature(string $feature): string
    {
        // Use xxHash64 via PHP hash extension (available in PHP 8.1+)
        if (function_exists('hash') && in_array('xxh64', hash_algos(), true)) {
            return str_pad(hash('xxh64', $feature), 16, '0', STR_PAD_LEFT);
        }

        // Fallback: expand to 64-bit hex (high 32 = crc32, low 32 = djb2-style hash)
        $crc = crc32($feature) & 0xFFFFFFFF;
        $hash = 5381;
        $len = strlen($feature);
        for ($i = 0; $i < $len; $i++) {
            $hash = (($hash << 5) + $hash) + ord($feature[$i]);
            $hash &= 0xFFFFFFFF;
        }

        return sprintf('%08x%08x', $crc, $hash & 0xFFFFFFFF);
    }

    /**
     * Calculate similarity between two SimHash fingerprints.
     * Returns value between 0.0 (completely different) and 1.0 (identical).
     */
    protected function calculateSimilarity(string $hash1, string $hash2): float
    {
        $hash1 = str_pad(strtolower($hash1), 16, '0', STR_PAD_LEFT);
        $hash2 = str_pad(strtolower($hash2), 16, '0', STR_PAD_LEFT);

        $hammingDistance = 0;
        $bitCount = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];

        $len = max(strlen($hash1), strlen($hash2));
        $hash1 = str_pad($hash1, $len, '0', STR_PAD_LEFT);
        $hash2 = str_pad($hash2, $len, '0', STR_PAD_LEFT);

        for ($i = 0; $i < $len; $i++) {
            $xor = hexdec($hash1[$i]) ^ hexdec($hash2[$i]);
            $hammingDistance += $bitCount[$xor];
        }

        return 1.0 - ($hammingDistance / self::HASH_BITS);
    }

    /**
     * Get all stored fingerprints from cache.
     */
    protected function getStoredFingerprints(string $keyPrefix): array
    {
        $indexKey = $keyPrefix . 'index';
        $fingerprints = Cache::get($indexKey, []);
        
        $result = [];
        foreach ($fingerprints as $fp) {
            $key = $keyPrefix . $fp;
            $data = Cache::get($key);
            if ($data && isset($data['content'])) {
                $result[$fp] = $data['content'];
            }
        }
        
        return $result;
    }

    /**
     * Update the fingerprint index.
     */
    protected function updateFingerprintIndex(string $fingerprint): void
    {
        $indexKey = self::CACHE_PREFIX . 'index';
        $fingerprints = Cache::get($indexKey, []);
        
        if (!in_array($fingerprint, $fingerprints, true)) {
            $fingerprints[] = $fingerprint;
            // Keep only last 10000 fingerprints to prevent unbounded growth
            if (count($fingerprints) > 10000) {
                $fingerprints = array_slice($fingerprints, -10000);
            }
            Cache::put($indexKey, $fingerprints, self::CACHE_TTL);
        }
    }

    /**
     * Clear all stored fingerprints.
     */
    public function clearFingerprints(): void
    {
        $indexKey = self::CACHE_PREFIX . 'index';
        $fingerprints = Cache::get($indexKey, []);
        
        foreach ($fingerprints as $fp) {
            Cache::forget(self::CACHE_PREFIX . $fp);
        }
        
        Cache::forget($indexKey);
    }

    /**
     * Get statistics about stored fingerprints.
     */
    public function getStats(): array
    {
        $indexKey = self::CACHE_PREFIX . 'index';
        $fingerprints = Cache::get($indexKey, []);
        
        return [
            'total_fingerprints' => count($fingerprints),
            'cache_ttl_seconds' => self::CACHE_TTL,
            'hash_bits' => self::HASH_BITS,
            'default_threshold' => self::DEFAULT_THRESHOLD,
        ];
    }
}