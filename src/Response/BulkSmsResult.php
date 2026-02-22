<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BulkSmsResult
{
    /** @var int */
    public $messageId;

    /** @var string */
    public $to;

    /** @var bool */
    public $success;

    /** @var string|null */
    public $error;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $result = new self();
        $result->messageId = (int) ($data['messageId'] ?? 0);
        $result->to        = (string) ($data['to'] ?? '');
        $result->success   = (bool) ($data['success'] ?? false);
        $result->error     = isset($data['error']) && $data['error'] !== '' ? (string) $data['error'] : null;

        return $result;
    }
}
