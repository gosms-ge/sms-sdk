<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BlacklistCheckResult
{
    /** @var string The number exactly as it was sent */
    public $input;

    /** @var string|null Normalized number; null when the input is invalid */
    public $number;

    /** @var bool True when the number is opted out (SMS to it would be blocked) */
    public $blocked;

    /** @var bool True when the input is not a valid phone number */
    public $invalid;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $result = new self();
        $result->input   = (string) ($data['input'] ?? '');
        $result->number  = isset($data['number']) && $data['number'] !== '' ? (string) $data['number'] : null;
        $result->blocked = (bool) ($data['blocked'] ?? false);
        $result->invalid = (bool) ($data['invalid'] ?? false);

        return $result;
    }
}
