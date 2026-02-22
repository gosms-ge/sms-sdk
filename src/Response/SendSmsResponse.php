<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class SendSmsResponse
{
    /** @var bool */
    public $success;

    /** @var int */
    public $messageId;

    /** @var string */
    public $from;

    /** @var string */
    public $to;

    /** @var string */
    public $text;

    /** @var string */
    public $sendAt;

    /** @var int */
    public $balance;

    /** @var string */
    public $encode;

    /** @var int */
    public $segment;

    /** @var int */
    public $smsCharacters;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success       = (bool) ($data['success'] ?? false);
        $response->messageId     = (int) ($data['messageId'] ?? $data['message_id'] ?? 0);
        $response->from          = (string) ($data['from'] ?? '');
        $response->to            = (string) ($data['to'] ?? '');
        $response->text          = (string) ($data['text'] ?? '');
        $response->sendAt        = (string) ($data['sendAt'] ?? '');
        $response->balance       = (int) ($data['balance'] ?? 0);
        $response->encode        = (string) ($data['encode'] ?? '');
        $response->segment       = (int) ($data['segment'] ?? 0);
        $response->smsCharacters = (int) ($data['smsCharacters'] ?? 0);

        return $response;
    }
}
