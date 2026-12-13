<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BlacklistCheckResponse
{
    /** @var bool */
    public $success;

    /** @var BlacklistCheckResult[] One result per input number, in request order */
    public $results = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success = (bool) ($data['success'] ?? false);
        $response->results = array_map(
            [BlacklistCheckResult::class, 'fromArray'],
            $data['results'] ?? []
        );

        return $response;
    }
}
