<?php

namespace UJM\ExoBundle\Library\Correction;

class AiCorrectionException extends \RuntimeException
{
    // each code has a translation (see the ai_correction_error_* keys)
    public const KEY_FORMAT = 'key_format';
    public const INVALID_KEY = 'invalid_key';
    public const NO_CREDIT = 'no_credit';
    public const UNKNOWN_MODEL = 'unknown_model';
    public const BAD_REQUEST = 'bad_request';
    public const RATE_LIMIT = 'rate_limit';
    public const UNAVAILABLE = 'unavailable';
    public const REFUSED = 'refused';
    public const TOO_LONG = 'too_long';
    public const INVALID_OUTPUT = 'invalid_output';

    /**
     * @param int|null $retryAfter the delay (in seconds) asked by the API before the next try
     */
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly bool $retryable = false,
        private readonly ?int $retryAfter = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
