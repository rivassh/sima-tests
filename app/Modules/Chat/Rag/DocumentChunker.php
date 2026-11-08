<?php

declare(strict_types=1);

namespace App\Modules\Chat\Rag;

/**
 * Splits long documents into overlapping chunks suitable for embedding.
 *
 * Chunk size is measured in characters, not tokens, so the behaviour is
 * identical for Persian and Latin text.
 */
class DocumentChunker
{
    public function __construct(
        protected int $chunkSize = 900,
        protected int $overlap = 150
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function chunk(string $text): array
    {
        $text = trim(preg_replace('/\r\n/', "\n", $text) ?? $text);

        if ($text === '') {
            return [];
        }

        if (mb_strlen($text, 'UTF-8') <= $this->chunkSize) {
            return [$text];
        }

        $chunks = [];
        $length = mb_strlen($text, 'UTF-8');
        $start = 0;

        while ($start < $length) {
            $end = min($start + $this->chunkSize, $length);
            $piece = mb_substr($text, $start, $end - $start, 'UTF-8');

            // Prefer a paragraph break near the end of the window.
            if ($end < $length) {
                $breakAt = mb_strrpos(mb_substr($piece, 0, -1, 'UTF-8'), "\n", 0, 'UTF-8');

                if ($breakAt !== false && $breakAt > (int) ($this->chunkSize * 0.5)) {
                    $piece = mb_substr($piece, 0, $breakAt, 'UTF-8');
                    $end = $start + $breakAt;
                }
            }

            $piece = trim($piece);

            if ($piece !== '') {
                $chunks[] = $piece;
            }

            if ($end >= $length) {
                break;
            }

            $next = $end - $this->overlap;

            if ($next <= $start) {
                $next = $end;
            }

            $start = $next;
        }

        return $chunks;
    }
}
