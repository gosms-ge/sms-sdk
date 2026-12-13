<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Exception;

class ApiException extends GoSmsException
{
    /** @var int */
    private $errorCode;

    /** @var string */
    private $errorMessage;

    /** @var int|null */
    private $retryAfter;

    /** @var array<int, class-string<self>> */
    private const ERROR_MAP = [
        100 => InvalidApiKeyException::class,
        101 => InvalidSenderException::class,
        102 => InsufficientBalanceException::class,
        103 => InvalidParametersException::class,
        104 => MessageNotFoundException::class,
        105 => InvalidPhoneException::class,
        106 => OtpFailedException::class,
        107 => SenderExistsException::class,
        108 => NotConfiguredException::class,
        109 => TooManyRequestsException::class,
        110 => AccountLockedException::class,
        111 => OtpExpiredException::class,
        112 => OtpAlreadyUsedException::class,
        113 => InvalidNoSmsNumberException::class,
        117 => BlacklistDeleteLimitException::class,
        118 => ServiceUnavailableException::class,
        119 => PermissionDeniedException::class,
    ];

    public function __construct(int $errorCode, string $errorMessage)
    {
        $this->errorCode = $errorCode;
        $this->errorMessage = $errorMessage;

        parent::__construct(
            sprintf('GoSMS API error %d: %s', $errorCode, $errorMessage),
            $errorCode
        );
    }

    public static function fromErrorCode(int $code, string $message): self
    {
        $class = self::ERROR_MAP[$code] ?? self::class;

        return new $class($code, $message);
    }

    public function getErrorCode(): int
    {
        return $this->errorCode;
    }

    public function getErrorMessage(): string
    {
        return $this->errorMessage;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function setRetryAfter(?int $retryAfter): void
    {
        $this->retryAfter = $retryAfter;
    }
}
