<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BlacklistEntryResult
{
    /** blacklistAdd(): the entry was created */
    public const STATUS_ADDED = 'added';

    /** blacklistAdd(): the entry was already on the blacklist */
    public const STATUS_EXISTS = 'exists';

    /** blacklistRemove(): the entry was removed */
    public const STATUS_REMOVED = 'removed';

    /** blacklistRemove(): no such entry */
    public const STATUS_NOT_FOUND = 'not_found';

    /** Both: the number (or destinationAddr) is invalid; see $error */
    public const STATUS_INVALID = 'invalid';

    /** @var string The number exactly as it was sent */
    public $input;

    /** @var string|null Normalized number; null when the input is invalid */
    public $number;

    /** @var string|null */
    public $destinationAddr;

    /** @var string One of the STATUS_* constants */
    public $status;

    /** @var string|null Reason when $status is "invalid" */
    public $error;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $result = new self();
        $result->input           = (string) ($data['input'] ?? '');
        $result->number          = isset($data['number']) && $data['number'] !== '' ? (string) $data['number'] : null;
        $result->destinationAddr = isset($data['destinationAddr']) && $data['destinationAddr'] !== ''
            ? (string) $data['destinationAddr']
            : null;
        $result->status          = (string) ($data['status'] ?? '');
        $result->error           = isset($data['error']) && $data['error'] !== '' ? (string) $data['error'] : null;

        return $result;
    }
}
