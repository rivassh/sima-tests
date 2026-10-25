<?php

namespace App\Modules\Chat\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Layer 5 — Language detection guard.
 *
 * Detects whether text is Persian, English, or mixed by character-class
 * analysis. No external NLP dependency required — pure PHP regex over
 * Unicode blocks.
 *
 * Persisan block: U+0600–U+06FF (Arabic) + U+0750–U+077F (Arabic Supplement)
 *   Includes Persian letters like پ، چ، ژ، گ.
 *
 * Returns the detected language so callers can enforce allowed languages
 * (return 422 on unsupported).
 */
class LanguageDetector
{
    protected const PERSIAN_PATTERN = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u';
    protected const ENGLISH_PATTERN = '/[a-zA-Z]/';

    /**
     * Detect the dominant language of the given text.
     *
     * @return 'persian'|'english'|'mixed'|'unknown'
     */
    public function detect(string $text): string
    {
        $persianCount = preg_match_all(self::PERSIAN_PATTERN, $text);
        $englishCount = preg_match_all(self::ENGLISH_PATTERN, $text);

        if ($persianCount === 0 && $englishCount === 0) {
            return 'unknown';
        }

        if ($persianCount > 0 && $englishCount > 0) {
            return 'mixed';
        }

        return $persianCount > 0 ? 'persian' : 'english';
    }

    /**
     * Enforce that the request text is in one of the allowed languages.
     * Returns a 422 JSON response if disallowed, otherwise null.
     *
     * @param string[] $allowedLanguages e.g. ['persian','english','mixed']
     */
    public function enforce(Request $request, array $allowedLanguages): ?JsonResponse
    {
        $text = $this->extractText($request);

        if ($text === '') {
            return null;
        }

        $detected = $this->detect($text);

        if (!in_array($detected, $allowedLanguages, true)) {
            return response()->json([
                'error' => 'language_not_allowed',
                'message' => "Detected language '{$detected}' is not supported. Allowed: " . implode(', ', $allowedLanguages),
                'detected' => $detected,
            ], 422);
        }

        return null;
    }

    protected function extractText(Request $request): string
    {
        $messages = $request->input('messages', []);

        if (!is_array($messages)) {
            return '';
        }

        $texts = [];
        foreach ($messages as $message) {
            if (isset($message['content']) && is_string($message['content'])) {
                $texts[] = $message['content'];
            }
        }

        return implode(' ', $texts);
    }
}
