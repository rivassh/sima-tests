<?php

namespace App\Services\Talent\Screening\V3\Security;

use InvalidArgumentException;

/**
 * Security hardening for v3.0 screening engine.
 * 
 * Provides:
 * - Input size limits
 * - PII redaction in logs/snippets
 * - Injection-safe JSON parsing
 * - Timeout bounds
 * - Rate limiting helpers
 */
class ScreeningSecurityService
{
    // Configurable limits
    public const MAX_DOSSIER_SIZE = 1_000_000; // 1MB max raw dossier
    public const MAX_CLAIMS = 500; // Max claims per dossier
    public const MAX_CLAIM_VALUE_LENGTH = 10_000; // Max length per claim value
    public const MAX_SOURCE_URL_LENGTH = 2_048; // Max source URL length
    public const MAX_ENTITY_ID_LENGTH = 255; // Max entity_id length
    public const DEFAULT_TIMEOUT_SECONDS = 30; // Max processing time
    
    // PII patterns to redact
    private const PII_PATTERNS = [
        'email' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
        'phone' => '/\b(?:\+?\d{1,3}[-.\s]?)?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}\b/',
        'national_id' => '/\b\d{10}\b/', // Generic 10-digit ID
        'credit_card' => '/\b(?:\d{4}[-\s]?){3}\d{4}\b/',
        'ip_address' => '/\b(?:\d{1,3}\.){3}\d{1,3}\b/',
    ];
    
    // Hedging words that should never appear in output
    public const HEDGING_WORDS = [
        'probably', 'likely', 'possibly', 'may', 'might', 'could',
        'appears', 'seems', 'suggests', 'indicates', 'presumably',
        'allegedly', 'reportedly', 'supposedly'
    ];

    /**
     * Validate and sanitize raw dossier input.
     * 
     * @param array $rawDossier
     * @param string $targetEntity
     * @return array Sanitized dossier
     * @throws InvalidArgumentException If validation fails
     */
    public function validateAndSanitizeInput(array $rawDossier, string $targetEntity): array
    {
        // Check entity_id length
        if (strlen($targetEntity) > self::MAX_ENTITY_ID_LENGTH) {
            throw new InvalidArgumentException(
                "target_entity exceeds maximum length of " . self::MAX_ENTITY_ID_LENGTH
            );
        }
        
        // Check dossier structure
        if (!isset($rawDossier['claims']) || !is_array($rawDossier['claims'])) {
            throw new InvalidArgumentException('raw_dossier must contain "claims" array');
        }
        
        $claims = $rawDossier['claims'];
        
        // Check claims count
        if (count($claims) > self::MAX_CLAIMS) {
            throw new InvalidArgumentException(
                "Too many claims: " . count($claims) . " (max: " . self::MAX_CLAIMS . ")"
            );
        }
        
        // Estimate JSON size
        $jsonSize = strlen(json_encode($rawDossier));
        if ($jsonSize > self::MAX_DOSSIER_SIZE) {
            throw new InvalidArgumentException(
                "Dossier size {$jsonSize} bytes exceeds maximum of " . self::MAX_DOSSIER_SIZE
            );
        }
        
        // Sanitize each claim
        $sanitizedClaims = [];
        foreach ($claims as $claim) {
            $sanitizedClaims[] = $this->sanitizeClaim($claim);
        }
        
        return ['claims' => $sanitizedClaims];
    }
    
    /**
     * Sanitize a single claim.
     */
    private function sanitizeClaim(array $claim): array
    {
        $attribute = $claim['attribute'] ?? '';
        $value = $claim['value'] ?? '';
        $source = $claim['source'] ?? '';
        
        // Validate required fields
        if (!is_string($attribute) || empty($attribute)) {
            throw new InvalidArgumentException('Claim attribute must be non-empty string');
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Claim value must be string');
        }
        if (!is_string($source)) {
            throw new InvalidArgumentException('Claim source must be string');
        }
        
        // Length limits
        if (strlen($value) > self::MAX_CLAIM_VALUE_LENGTH) {
            throw new InvalidArgumentException(
                "Claim value exceeds maximum length of " . self::MAX_CLAIM_VALUE_LENGTH
            );
        }
        if (strlen($source) > self::MAX_SOURCE_URL_LENGTH) {
            throw new InvalidArgumentException(
                "Source URL exceeds maximum length of " . self::MAX_SOURCE_URL_LENGTH
            );
        }
        
        // Injection-safe: ensure no control characters
        $value = $this->stripControlChars($value);
        $source = $this->stripControlChars($source);
        $attribute = $this->stripControlChars($attribute);
        
        // Validate source is a valid URL format (basic check)
        if (!empty($source) && !$this->isValidUrl($source)) {
            throw new InvalidArgumentException('Source must be a valid URL');
        }
        
        return [
            'attribute' => $attribute,
            'value' => $value,
            'source' => $source,
        ];
    }
    
    /**
     * Strip control characters that could be used for injection.
     */
    private function stripControlChars(string $input): string
    {
        // Remove null bytes, vertical tabs, form feeds, etc.
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input);
    }
    
    /**
     * Basic URL validation.
     */
    private function isValidUrl(string $url): bool
    {
        $parsed = parse_url($url);
        return $parsed !== false 
            && isset($parsed['scheme']) 
            && isset($parsed['host'])
            && in_array(strtolower($parsed['scheme']), ['http', 'https']);
    }
    
    /**
     * Redact PII from text for logging/output.
     */
    public function redactPii(string $text): string
    {
        $redacted = $text;
        
        foreach (self::PII_PATTERNS as $type => $pattern) {
            $redacted = preg_replace($pattern, '[REDACTED_' . strtoupper($type) . ']', $redacted);
        }
        
        return $redacted;
    }
    
    /**
     * Redact PII from array recursively.
     */
    public function redactPiiArray(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $result[$key] = $this->redactPii($value);
            } elseif (is_array($value)) {
                $result[$key] = $this->redactPiiArray($value);
            } else {
                $result[$key] = $value;
            }
        }
        return $result;
    }
    
    /**
     * Check for hedging words in text (should not appear in output).
     */
    public function containsHedging(string $text): array
    {
        $found = [];
        $lowerText = strtolower($text);
        
        foreach (self::HEDGING_WORDS as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $lowerText)) {
                $found[] = $word;
            }
        }
        
        return $found;
    }
    
    /**
     * Safe JSON decode with size/depth limits.
     */
    public function safeJsonDecode(string $json, int $maxDepth = 10): mixed
    {
        // Check size before decoding
        if (strlen($json) > self::MAX_DOSSIER_SIZE) {
            throw new InvalidArgumentException('JSON input too large');
        }
        
        // Decode with depth limit
        $result = json_decode($json, true, $maxDepth, JSON_THROW_ON_ERROR);
        
        return $result;
    }
    
    /**
     * Get rate limit key for entity.
     */
    public function getRateLimitKey(string $entityId): string
    {
        return 'screening:v3:' . hash('sha256', $entityId);
    }
}
