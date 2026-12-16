<?php

declare(strict_types=1);

namespace App\Modules\Chat\Services\Embedding;

use App\Modules\Chat\Contracts\EmbeddingProviderInterface;

/**
 * Deterministic local encoder based on the hashing trick.
 *
 * Text is tokenised into word and character n-grams, each n-gram is hashed
 * into a fixed number of buckets with a signed weight, and the resulting
 * sparse vector is L2-normalised. The cosine similarity between two such
 * vectors approximates their lexical overlap.
 *
 * Why this exists: the production container must not load a transformer
 * (1.5 GB RAM budget), and no funded embedding endpoint is reachable from
 * this host. This encoder gives the pgvector index real semantic-ish recall
 * with zero memory overhead and no network dependency.
 *
 * Character n-grams are included because the corpus mixes Persian and Latin
 * scripts: character shingles give partial-word matches where whole-token
 * matching fails.
 */
class HashingEmbeddingProvider implements EmbeddingProviderInterface
{
    protected int $dimensions;

    protected int $wordNgramMax;

    protected int $charNgramSize;

    public function __construct(int $dimensions = 384, int $wordNgramMax = 2, int $charNgramSize = 3)
    {
        $this->dimensions = $dimensions;
        $this->wordNgramMax = $wordNgramMax;
        $this->charNgramSize = $charNgramSize;
    }

    public function embed(string $text): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);

        foreach ($this->features($text) as $feature => $weight) {
            $hash = crc32($feature);
            $bucket = $hash % $this->dimensions;
            // Signed hashing keeps collisions unbiased.
            $sign = (($hash >> 16) & 1) === 0 ? 1.0 : -1.0;
            $vector[$bucket] += $sign * $weight;
        }

        return $this->normalize($vector);
    }

    public function embedBatch(array $texts): array
    {
        $out = [];

        foreach ($texts as $text) {
            $out[] = $this->embed((string) $text);
        }

        return $out;
    }

    public function dimensions(): int
    {
        return $this->dimensions;
    }

    /**
     * Extract the weighted n-gram features of a text.
     *
     * @return array<string, float>
     */
    protected function features(string $text): array
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        $normalized = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        if ($normalized === '') {
            return [];
        }

        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $counts = [];

        for ($n = 1; $n <= $this->wordNgramMax; $n++) {
            $count = count($tokens) - $n + 1;

            for ($i = 0; $i < $count; $i++) {
                $gram = implode(' ', array_slice($tokens, $i, $n));
                $counts['w:' . $gram] = ($counts['w:' . $gram] ?? 0) + 1;
            }
        }

        foreach ($tokens as $token) {
            if (mb_strlen($token, 'UTF-8') < $this->charNgramSize) {
                continue;
            }

            $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $limit = count($chars) - $this->charNgramSize + 1;

            for ($i = 0; $i < $limit; $i++) {
                $shingle = implode('', array_slice($chars, $i, $this->charNgramSize));
                $counts['c:' . $shingle] = ($counts['c:' . $shingle] ?? 0) + 1;
            }
        }

        // Sub-linear term weighting keeps repeated words from dominating.
        $features = [];
        foreach ($counts as $feature => $count) {
            $features[$feature] = 1.0 + log((float) $count);
        }

        return $features;
    }

    /**
     * @param array<int, float> $vector
     * @return array<int, float>
     */
    protected function normalize(array $vector): array
    {
        $sum = 0.0;
        foreach ($vector as $value) {
            $sum += $value * $value;
        }

        $norm = sqrt($sum);

        if ($norm <= 0.0) {
            return $vector;
        }

        foreach ($vector as $index => $value) {
            $vector[$index] = $value / $norm;
        }

        return $vector;
    }
}
