<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

/**
 * Response of blacklistAdd() and blacklistRemove().
 */
final class BlacklistWriteResponse
{
    /** @var bool */
    public $success;

    /** @var BlacklistEntryResult[] One result per input entry, in request order */
    public $results = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success = (bool) ($data['success'] ?? false);
        $response->results = array_map(
            [BlacklistEntryResult::class, 'fromArray'],
            $data['results'] ?? []
        );

        return $response;
    }
}
