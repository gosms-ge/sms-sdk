<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class CheckSmsResponse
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

    /** @var string */
    public $encode;

    /** @var int */
    public $segment;

    /** @var int */
    public $smsCharacters;

    /** @var string One of: IN_PROGRESS, DELIVERED, REJECTED, EXPIRED, QUEUE, DELETED, ENROUTE */
    public $status;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success       = (bool) ($data['success'] ?? false);
        $response->messageId     = (int) ($data['messageId'] ?? 0);
        $response->from          = (string) ($data['from'] ?? '');
        $response->to            = (string) ($data['to'] ?? '');
        $response->text          = (string) ($data['text'] ?? '');
        $response->sendAt        = (string) ($data['sendAt'] ?? '');
        $response->encode        = (string) ($data['encode'] ?? '');
        $response->segment       = (int) ($data['segment'] ?? 0);
        $response->smsCharacters = (int) ($data['smsCharacters'] ?? 0);
        $response->status        = (string) ($data['status'] ?? '');

        return $response;
    }
}
