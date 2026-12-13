<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BlacklistListItem
{
    /** @var string */
    public $number;

    /** @var string|null Short code the opt-out applies to; null = no short code */
    public $destinationAddr;

    /** @var string */
    public $createdAt;

    /** @var string Pass the last seen value as `updatedSince` to start the next sync */
    public $updatedAt;

    /** @var bool True when the entry was removed (only returned when updatedSince is set) */
    public $deleted;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $item = new self();
        $item->number          = (string) ($data['number'] ?? '');
        $item->destinationAddr = isset($data['destinationAddr']) ? (string) $data['destinationAddr'] : null;
        $item->createdAt       = (string) ($data['createdAt'] ?? '');
        $item->updatedAt       = (string) ($data['updatedAt'] ?? '');
        $item->deleted         = (bool) ($data['deleted'] ?? false);

        return $item;
    }
}
