<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class SendOtpResponse
{
    /** @var bool */
    public $success;

    /** @var string */
    public $hash;

    /** @var int */
    public $balance;

    /** @var string */
    public $to;

    /** @var string */
    public $sendAt;

    /** @var string */
    public $encode;

    /** @var int */
    public $segment;

    /** @var int */
    public $smsCharacters;

    /** @var RateLimitInfo|null */
    public $rateLimitInfo;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success       = (bool) ($data['success'] ?? false);
        $response->hash          = (string) ($data['hash'] ?? '');
        $response->balance       = (int) ($data['balance'] ?? 0);
        $response->to            = (string) ($data['to'] ?? '');
        $response->sendAt        = (string) ($data['sendAt'] ?? '');
        $response->encode        = (string) ($data['encode'] ?? '');
        $response->segment       = (int) ($data['segment'] ?? 0);
        $response->smsCharacters = (int) ($data['smsCharacters'] ?? 0);

        return $response;
    }
}
