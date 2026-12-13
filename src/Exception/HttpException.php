<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Exception;

/**
 * The API answered, but not with a usable GoSMS response: a non-2xx status
 * without an `errorCode` in the body (e.g. 404 from a wrong URL, 502 from a
 * proxy), or a 2xx whose body is not a JSON object.
 *
 * Responses that carry an `errorCode` still throw the mapped ApiException
 * subclass, whatever the HTTP status.
 *
 * Extends NetworkException, so existing `catch (NetworkException $e)` blocks
 * (which already caught invalid-JSON responses) keep working.
 */
final class HttpException extends NetworkException
{
    /** Max length of the raw body kept on the exception */
    public const BODY_LIMIT = 500;

    /** @var int */
    private $statusCode;

    /** @var string */
    private $reasonPhrase;

    /** @var string */
    private $responseBody;

    public function __construct(string $message, int $statusCode, string $reasonPhrase, string $responseBody)
    {
        $this->statusCode = $statusCode;
        $this->reasonPhrase = $reasonPhrase;
        $this->responseBody = strlen($responseBody) > self::BODY_LIMIT
            ? substr($responseBody, 0, self::BODY_LIMIT) . '...'
            : $responseBody;

        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getReasonPhrase(): string
    {
        return $this->reasonPhrase;
    }

    /** Raw response body, truncated to BODY_LIMIT bytes */
    public function getResponseBody(): string
    {
        return $this->responseBody;
    }

    /** True for 5xx and 429: the request may succeed if retried later. The SDK does not retry. */
    public function isRetryable(): bool
    {
        return $this->statusCode >= 500 || $this->statusCode === 429;
    }
}
