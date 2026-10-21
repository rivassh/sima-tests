<?php

declare(strict_types=1);

namespace App\Modules\Chat\Contracts;

/**
 * Produces a dense vector representation of a text.
 *
 * The chat path never loads an embedding model into the web container: the
 * production stack must stay under 1.5 GB RAM. Implementations are therefore
 * either a cheap deterministic local encoder (feature hashing) or a remote
 * call to an embedding service that runs elsewhere.
 */
interface EmbeddingProviderInterface
{
    /**
     * Embed a single text.
     *
     * @param string $text
     * @return array<int, float> A vector of length dimensions().
     */
    public function embed(string $text): array;

    /**
     * Embed a batch of texts.
     *
     * @param array<int, string> $texts
     * @return array<int, array<int, float>>
     */
    public function embedBatch(array $texts): array;

    /**
     * The dimensionality of the produced vectors.
     */
    public function dimensions(): int;
}
