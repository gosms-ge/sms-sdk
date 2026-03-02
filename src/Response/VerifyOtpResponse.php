<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class VerifyOtpResponse
{
    /** @var bool */
    public $success;

    /** @var bool */
    public $verify;

    /** @var RateLimitInfo|null */
    public $rateLimitInfo;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success = (bool) ($data['success'] ?? false);
        $response->verify  = (bool) ($data['verify'] ?? false);

        return $response;
    }
}
