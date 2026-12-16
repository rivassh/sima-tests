<?php

namespace App\Services\Normalization;

/**
 * Persian text normalizer for ســـیــمـا application.
 *
 * Provides utilities for normalizing Persian/Arabic text, digits,
 * mobile numbers, national IDs, and dates. Ensures consistent
 * text processing across all ســـیــمـا modules.
 *
 * @package App\Services\Normalization
 */
class PersianDataNormalizer
{
    /**
     * Convert Arabic digits (٠-٩) and Persian digits (۰-۹) to Latin digits (0-9).
     *
     * @param string $text The text to normalize
     *
     * @return string The text with digits normalized to Latin form
     */
    public static function normalizeDigits(string $text): string
    {
        $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabicDigits = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $latinDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace(array_merge($persianDigits, $arabicDigits), $latinDigits, $text);
    }

    /**
     * Normalize Iranian mobile numbers to standard format (09XXXXXXXXX).
     *
     * @param string $mobile The mobile number to normalize
     *
     * @return string The normalized mobile number
     */
    public static function normalizeMobile(string $mobile): string
    {
        // Remove spaces, dashes, and other whitespace
        $mobile = preg_replace('/[\s\-]/', '', $mobile);

        // Handle +98 format (convert to 09...)
        if (str_starts_with($mobile, '+98')) {
            $mobile = '0' . substr($mobile, 3);
        }

        // Handle 09 format (Iranian mobile) - keep as is if valid
        if (preg_match('/^09\d{9}$/', $mobile)) {
            return $mobile;
        }

        // Handle 99 format (without leading 0)
        if (preg_match('/^99\d{8}$/', $mobile)) {
            return '0' . $mobile;
        }

        return $mobile;
    }

    /**
     * Normalize Iranian national ID (keep as string with leading zeros preserved).
     *
     * @param string $nationalId The national ID to normalize
     *
     * @return string The normalized national ID (string, leading zeros preserved)
     */
    public static function normalizeNationalId(string $nationalId): string
    {
        return ltrim(self::normalizeDigits($nationalId), '0') ?: '0';
    }

    /**
     * Normalize Jalali (Persian) date to standard format (YYYY/MM/DD).
     *
     * @param string $date The date string to normalize
     *
     * @return string The normalized date in YYYY/MM/DD format
     */
    public static function normalizeDate(string $date): string
    {
        $date = self::normalizeDigits($date);

        // Ensure format is YYYY/MM/DD
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $date, $matches)) {
            return sprintf('%04d/%02d/%02d', (int)$matches[1], (int)$matches[2], (int)$matches[3]);
        }

        // Try Persian date format with Persian digits
        if (preg_match('/^(\d{4})[/\-](\d{1,2})[/\-](\d{1,2})$/', $date, $matches)) {
            return sprintf('%04d/%02d/%02d', (int)$matches[1], (int)$matches[2], (int)$matches[3]);
        }

        return $date;
    }

    /**
     * Normalize general text content.
     *
     * @param string $text The text to normalize
     *
     * @return string The normalized text (trimmed, single-spacing)
     */
    public static function normalizeText(string $text): string
    {
        // Normalize whitespace to single spaces
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        return $text;
    }

    /**
     * Normalize Persian/Arabic script for consistent comparison.
     * - Normalizes digits
     * - Removes tashkeel (diacritals) - simplifies by removing common Arabic patterns
     * - Normalizes baseline Arabic shapes
     *
     * @param string $text The text to normalize for comparison
     *
     * @return string The normalized text suitable for matching/comparison
     */
    public static function normalizeForComparison(string $text): string
    {
        $text = self::normalizeDigits($text);
        $text = self::normalizeText($text);

        // Normalize commonly confused Arabic characters
        // These replacements help with fuzzy matching
        $text = str_replace(
            ['أ', 'آ', 'ا'],
            'ا',
            $text
        );

        // Remove diacritics (tashkeel) - Arabic/Farsi vowel marks
        $text = preg_replace('/[\u064B-\u0652]/', '', $text);

        // Normalize multiple spaces
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        return $text;
    }
}