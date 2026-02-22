<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BalanceResponse
{
    /** @var bool */
    public $success;

    /** @var int */
    public $balance;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success = (bool) ($data['success'] ?? false);
        $response->balance = (int) ($data['balance'] ?? 0);

        return $response;
    }
}
