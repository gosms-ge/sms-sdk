<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class CreateSenderResponse
{
    /** @var bool */
    public $success;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success = (bool) ($data['success'] ?? false);

        return $response;
    }
}
