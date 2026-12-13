<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Tests\Unit\Exception;

use GoSmsGe\SmsSDK\Exception\AccountLockedException;
use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\BlacklistDeleteLimitException;
use GoSmsGe\SmsSDK\Exception\InsufficientBalanceException;
use GoSmsGe\SmsSDK\Exception\InvalidApiKeyException;
use GoSmsGe\SmsSDK\Exception\InvalidNoSmsNumberException;
use GoSmsGe\SmsSDK\Exception\InvalidParametersException;
use GoSmsGe\SmsSDK\Exception\InvalidPhoneException;
use GoSmsGe\SmsSDK\Exception\InvalidSenderException;
use GoSmsGe\SmsSDK\Exception\MessageNotFoundException;
use GoSmsGe\SmsSDK\Exception\NotConfiguredException;
use GoSmsGe\SmsSDK\Exception\OtpAlreadyUsedException;
use GoSmsGe\SmsSDK\Exception\OtpExpiredException;
use GoSmsGe\SmsSDK\Exception\OtpFailedException;
use GoSmsGe\SmsSDK\Exception\PermissionDeniedException;
use GoSmsGe\SmsSDK\Exception\SenderExistsException;
use GoSmsGe\SmsSDK\Exception\ServiceUnavailableException;
use GoSmsGe\SmsSDK\Exception\TooManyRequestsException;
use PHPUnit\Framework\TestCase;

class ApiExceptionTest extends TestCase
{
    /**
     * @dataProvider errorCodeProvider
     */
    public function testFromErrorCodeMapsCorrectly(int $code, string $expectedClass): void
    {
        $exception = ApiException::fromErrorCode($code, 'Test message');

        $this->assertInstanceOf($expectedClass, $exception);
        $this->assertSame($code, $exception->getErrorCode());
        $this->assertSame('Test message', $exception->getErrorMessage());
        $this->assertSame($code, $exception->getCode());
    }

    /**
     * @return array<string, array{int, class-string<ApiException>}>
     */
    public static function errorCodeProvider(): array
    {
        return [
            'Invalid API key (100)'          => [100, InvalidApiKeyException::class],
            'Invalid sender (101)'           => [101, InvalidSenderException::class],
            'Insufficient balance (102)'     => [102, InsufficientBalanceException::class],
            'Invalid parameters (103)'       => [103, InvalidParametersException::class],
            'Message not found (104)'        => [104, MessageNotFoundException::class],
            'Invalid phone (105)'            => [105, InvalidPhoneException::class],
            'OTP failed (106)'               => [106, OtpFailedException::class],
            'Sender exists (107)'            => [107, SenderExistsException::class],
            'Not configured (108)'           => [108, NotConfiguredException::class],
            'Too many requests (109)'        => [109, TooManyRequestsException::class],
            'Account locked (110)'           => [110, AccountLockedException::class],
            'OTP expired (111)'              => [111, OtpExpiredException::class],
            'OTP already used (112)'         => [112, OtpAlreadyUsedException::class],
            'Invalid noSmsNumber (113)'      => [113, InvalidNoSmsNumberException::class],
            'Blacklist delete limit (117)'   => [117, BlacklistDeleteLimitException::class],
            'Service unavailable (118)'      => [118, ServiceUnavailableException::class],
            'Permission denied (119)'        => [119, PermissionDeniedException::class],
        ];
    }

    public function testUnknownErrorCodeReturnsGenericApiException(): void
    {
        $exception = ApiException::fromErrorCode(999, 'Unknown error');

        $this->assertInstanceOf(ApiException::class, $exception);
        // Should NOT be a specific subclass
        $this->assertSame(ApiException::class, get_class($exception));
        $this->assertSame(999, $exception->getErrorCode());
    }

    public function testExceptionMessageFormat(): void
    {
        $exception = ApiException::fromErrorCode(102, 'Insufficient SMS balance');

        $this->assertSame('GoSMS API error 102: Insufficient SMS balance', $exception->getMessage());
    }
}
