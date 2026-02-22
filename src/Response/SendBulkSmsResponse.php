<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class SendBulkSmsResponse
{
    /** @var bool */
    public $success;

    /** @var int */
    public $totalCount;

    /** @var int */
    public $successCount;

    /** @var int */
    public $failedCount;

    /** @var int */
    public $balance;

    /** @var string */
    public $from;

    /** @var string */
    public $text;

    /** @var string */
    public $encode;

    /** @var int */
    public $segment;

    /** @var int */
    public $smsCharacters;

    /** @var BulkSmsResult[] */
    public $messages = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success       = (bool) ($data['success'] ?? false);
        $response->totalCount    = (int) ($data['totalCount'] ?? 0);
        $response->successCount  = (int) ($data['successCount'] ?? 0);
        $response->failedCount   = (int) ($data['failedCount'] ?? 0);
        $response->balance       = (int) ($data['balance'] ?? 0);
        $response->from          = (string) ($data['from'] ?? '');
        $response->text          = (string) ($data['text'] ?? '');
        $response->encode        = (string) ($data['encode'] ?? '');
        $response->segment       = (int) ($data['segment'] ?? 0);
        $response->smsCharacters = (int) ($data['smsCharacters'] ?? 0);
        $response->messages      = array_map(
            [BulkSmsResult::class, 'fromArray'],
            $data['messages'] ?? []
        );

        return $response;
    }
}
