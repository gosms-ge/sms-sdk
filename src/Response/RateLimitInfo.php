<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class RateLimitInfo
{
    /** @var int|null */
    public $limit;

    /** @var int|null */
    public $remaining;

    /** @var int|null */
    public $retryAfter;

    /**
     * @param array<string, string|null> $headers
     */
    public static function fromHeaders(array $headers): ?self
    {
        $limit = $headers['X-RateLimit-Limit'] ?? null;
        $remaining = $headers['X-RateLimit-Remaining'] ?? null;
        $retryAfter = $headers['Retry-After'] ?? null;

        if ($limit === null && $remaining === null && $retryAfter === null) {
            return null;
        }

        $info = new self();
        $info->limit = $limit !== null ? (int) $limit : null;
        $info->remaining = $remaining !== null ? (int) $remaining : null;
        $info->retryAfter = $retryAfter !== null ? (int) $retryAfter : null;

        return $info;
    }
}
