<?php

namespace App\Crawlers\Exceptions;

use RuntimeException;

/**
 * Base exception for crawler-related errors.
 *
 * @package App\Crawlers\Exceptions
 */
class CrawlerException extends RuntimeException
{
    /** @var string|null Source name where the error occurred */
    protected ?string $source;

    /** @var string|null Error code from the source API */
    protected ?string $errorCode;

    /**
     * Constructor
     *
     * @param string $message Error message
     * @param int $code HTTP status code or error code
     * @param string|null $source Source name
     * @param string|null $errorCode Source-specific error code
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?string $source = null,
        ?string $errorCode = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->source = $source;
        $this->errorCode = $errorCode;
    }

    /**
     * Get the source name where the error occurred.
     *
     * @return string|null
     */
    public function getSource(): ?string
    {
        return $this->source;
    }

    /**
     * Get the source-specific error code.
     *
     * @return string|null
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }
}