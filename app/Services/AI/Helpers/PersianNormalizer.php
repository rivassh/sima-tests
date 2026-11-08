<?php

namespace App\Services\AI\Helpers;

class PersianNormalizer
{
    public function normalizeText(string $text): string
    {
        // Convert Persian to Latin-based transcription
        $transliterations = [
            'آ' => 'a',
            'ب' => 'b',
            'پ' => 'p',
            'ت' => 't',
            'ث' => 's',
            'ج' => 'j',
            'چ' => 'ch',
            'ح' => 'h',
            'خ' => 'kh',
            'د' => 'd',
            'ذ' => 'z',
            'ر' => 'r',
            'ز' => 'z',
            'س' => 's',
            'ش' => 'sh',
            'ص' => 's',
            'ض' => 'z',
            'ط' => 't',
            'ظ' => 'z',
            'ع' => 'a',
            'غ' => 'gh',
            'ف' => 'f',
            'ق' => 'gh',
            'ک' => 'k',
            'گ' => 'g',
            'ل' => 'l',
            'م' => 'm',
            'ن' => 'n',
            'و' => 'o',
            'ه' => 'h',
            'ی' => 'i',
            'ئ' => 'ye',
            'ؤ' => 'oe',
            'َ' => 'a', // fatha
            'ِ' => 'i', // kasra
            'ُ' => 'u', // damma
            'ً' => 'an', // tanwin
            'ٍ' => 'in', // tanwin
            'ٌ' => 'un', // tanwin
            'ّ' => '', // shadda
            'ـ' => '', // tatweel
            'ٔ' => '', // hamza
            'ٕ' => '', // hamza
            '۔' => '.', // persian period
            '«' => '"',
            '»' => '"',
            '؟' => '?',
        ];

        return strtr($text, $transliterations);
    }

    public function cleanText(string $text): string
    {
        // Remove extra whitespace and normalize
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        return $text;
    }

    public function normalizeAndClean(string $text): string
    {
        $normalized = $this->normalizeText($text);
        return $this->cleanText($normalized);
    }
}