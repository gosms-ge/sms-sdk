<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Tests\Unit;

use GoSmsGe\SmsSDK\GoSmsClient;
use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\InsufficientBalanceException;
use GoSmsGe\SmsSDK\Exception\InvalidApiKeyException;
use GoSmsGe\SmsSDK\Exception\InvalidPhoneException;
use GoSmsGe\SmsSDK\Exception\MessageNotFoundException;
use GoSmsGe\SmsSDK\Exception\NetworkException;
use GoSmsGe\SmsSDK\Exception\OtpExpiredException;
use GoSmsGe\SmsSDK\Exception\SenderExistsException;
use GoSmsGe\SmsSDK\Exception\TooManyRequestsException;
use GoSmsGe\SmsSDK\Response\BalanceResponse;
use GoSmsGe\SmsSDK\Response\CheckSmsResponse;
use GoSmsGe\SmsSDK\Response\CreateSenderResponse;
use GoSmsGe\SmsSDK\Response\SendBulkSmsResponse;
use GoSmsGe\SmsSDK\Response\SendOtpResponse;
use GoSmsGe\SmsSDK\Response\SendSmsResponse;
use GoSmsGe\SmsSDK\Response\VerifyOtpResponse;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

class GoSmsClientTest extends TestCase
{
    private function createClient(int $status, string $body): GoSmsClient
    {
        $mockClient = new MockClient();
        $mockClient->addResponse(new Response($status, [], $body));

        $factory = new Psr17Factory();

        return new GoSmsClient(
            'test-api-key',
            'https://api.gosms.ge',
            $mockClient,
            $factory,
            $factory
        );
    }

    // ── sendSms ──────────────────────────────────────────

    public function testSendSmsSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success'       => true,
            'messageId'     => 12345,
            'message_id'    => 12345,
            'from'          => 'TEST',
            'to'            => '995555123456',
            'text'          => 'Hello',
            'sendAt'        => '2025-01-15T10:30:00.000Z',
            'balance'       => 99,
            'encode'        => 'default',
            'segment'       => 1,
            'smsCharacters' => 5,
        ]));

        $response = $client->sendSms('TEST', '995555123456', 'Hello');

        $this->assertInstanceOf(SendSmsResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertSame(12345, $response->messageId);
        $this->assertSame('TEST', $response->from);
        $this->assertSame('995555123456', $response->to);
        $this->assertSame(99, $response->balance);
        $this->assertSame('default', $response->encode);
        $this->assertSame(1, $response->segment);
        $this->assertSame(5, $response->smsCharacters);
    }

    public function testSendSmsInsufficientBalance(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 102,
            'message'   => 'Insufficient SMS balance',
        ]));

        $this->expectException(InsufficientBalanceException::class);
        $client->sendSms('TEST', '995555123456', 'Hello');
    }

    public function testSendSmsInvalidPhone(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 105,
            'message'   => 'Invalid phone number format',
        ]));

        try {
            $client->sendSms('TEST', 'invalid', 'Hello');
            $this->fail('Expected InvalidPhoneException');
        } catch (InvalidPhoneException $e) {
            $this->assertSame(105, $e->getErrorCode());
            $this->assertSame('Invalid phone number format', $e->getErrorMessage());
        }
    }

    public function testSendSmsInvalidApiKey(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 100,
            'message'   => 'Invalid or missing API key',
        ]));

        $this->expectException(InvalidApiKeyException::class);
        $client->sendSms('TEST', '995555123456', 'Hello');
    }

    // ── sendBulkSms ──────────────────────────────────────

    public function testSendBulkSmsSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success'       => true,
            'totalCount'    => 2,
            'successCount'  => 2,
            'failedCount'   => 0,
            'balance'       => 98,
            'from'          => 'TEST',
            'text'          => 'Bulk msg',
            'encode'        => 'default',
            'segment'       => 1,
            'smsCharacters' => 8,
            'messages'      => [
                ['messageId' => 100, 'to' => '995555111111', 'success' => true],
                ['messageId' => 101, 'to' => '995555222222', 'success' => true],
            ],
        ]));

        $response = $client->sendBulkSms('TEST', ['995555111111', '995555222222'], 'Bulk msg');

        $this->assertInstanceOf(SendBulkSmsResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertSame(2, $response->totalCount);
        $this->assertSame(2, $response->successCount);
        $this->assertSame(0, $response->failedCount);
        $this->assertCount(2, $response->messages);
        $this->assertSame(100, $response->messages[0]->messageId);
        $this->assertSame('995555222222', $response->messages[1]->to);
    }

    public function testSendBulkSmsWithFailures(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success'       => true,
            'totalCount'    => 2,
            'successCount'  => 1,
            'failedCount'   => 1,
            'balance'       => 99,
            'from'          => 'TEST',
            'text'          => 'Msg',
            'encode'        => 'default',
            'segment'       => 1,
            'smsCharacters' => 3,
            'messages'      => [
                ['messageId' => 200, 'to' => '995555111111', 'success' => true],
                ['messageId' => 0, 'to' => '995555000000', 'success' => false, 'error' => 'Blacklisted'],
            ],
        ]));

        $response = $client->sendBulkSms('TEST', ['995555111111', '995555000000'], 'Msg');

        $this->assertSame(1, $response->failedCount);
        $this->assertFalse($response->messages[1]->success);
        $this->assertSame('Blacklisted', $response->messages[1]->error);
    }

    // ── checkSms ─────────────────────────────────────────

    public function testCheckSmsSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success'       => true,
            'messageId'     => 12345,
            'from'          => 'TEST',
            'to'            => '995555123456',
            'text'          => 'Hello',
            'sendAt'        => '2025-01-15T10:30:00Z',
            'encode'        => 'default',
            'segment'       => 1,
            'smsCharacters' => 5,
            'status'        => 'DELIVERED',
        ]));

        $response = $client->checkSms(12345);

        $this->assertInstanceOf(CheckSmsResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertSame(12345, $response->messageId);
        $this->assertSame('DELIVERED', $response->status);
    }

    public function testCheckSmsNotFound(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 104,
            'message'   => 'Message ID not found',
        ]));

        $this->expectException(MessageNotFoundException::class);
        $client->checkSms(99999);
    }

    // ── getBalance ───────────────────────────────────────

    public function testGetBalanceSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success' => true,
            'balance' => 5000,
        ]));

        $response = $client->getBalance();

        $this->assertInstanceOf(BalanceResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertSame(5000, $response->balance);
    }

    // ── sendOtp ──────────────────────────────────────────

    public function testSendOtpSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success'       => true,
            'hash'          => 'abc123hash',
            'balance'       => 4999,
            'to'            => '995555123456',
            'sendAt'        => '2025-01-15T10:30:00Z',
            'encode'        => 'default',
            'segment'       => 1,
            'smsCharacters' => 45,
        ]));

        $response = $client->sendOtp('995555123456');

        $this->assertInstanceOf(SendOtpResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertSame('abc123hash', $response->hash);
        $this->assertSame(4999, $response->balance);
    }

    public function testSendOtpRateLimited(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 109,
            'message'   => 'Too many OTP requests',
        ]));

        $this->expectException(TooManyRequestsException::class);
        $client->sendOtp('995555123456');
    }

    // ── verifyOtp ────────────────────────────────────────

    public function testVerifyOtpSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success' => true,
            'verify'  => true,
        ]));

        $response = $client->verifyOtp('995555123456', 'abc123hash', '1234');

        $this->assertInstanceOf(VerifyOtpResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertTrue($response->verify);
    }

    public function testVerifyOtpWrongCode(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success' => false,
            'verify'  => false,
        ]));

        $response = $client->verifyOtp('995555123456', 'abc123hash', '0000');

        $this->assertFalse($response->success);
        $this->assertFalse($response->verify);
    }

    public function testVerifyOtpExpired(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 111,
            'message'   => 'OTP expired',
        ]));

        $this->expectException(OtpExpiredException::class);
        $client->verifyOtp('995555123456', 'abc123hash', '1234');
    }

    // ── createSender ─────────────────────────────────────

    public function testCreateSenderSuccess(): void
    {
        $client = $this->createClient(200, (string) json_encode([
            'success' => true,
        ]));

        $response = $client->createSender('NewBrand');

        $this->assertInstanceOf(CreateSenderResponse::class, $response);
        $this->assertTrue($response->success);
    }

    public function testCreateSenderAlreadyExists(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 107,
            'message'   => 'Sender name already exists',
        ]));

        $this->expectException(SenderExistsException::class);
        $client->createSender('ExistingBrand');
    }

    // ── Transport errors ─────────────────────────────────

    public function testNetworkExceptionOnInvalidJson(): void
    {
        $client = $this->createClient(200, '<html>502 Bad Gateway</html>');

        $this->expectException(NetworkException::class);
        $this->expectExceptionMessageMatches('/Invalid JSON/');
        $client->getBalance();
    }

    public function testNetworkExceptionOnTransportFailure(): void
    {
        $mockClient = new MockClient();
        $mockClient->addException(
            new class('Connection refused') extends \RuntimeException implements \Psr\Http\Client\ClientExceptionInterface {}
        );

        $factory = new Psr17Factory();
        $client = new GoSmsClient('test-key', 'https://api.gosms.ge', $mockClient, $factory, $factory);

        $this->expectException(NetworkException::class);
        $this->expectExceptionMessage('Connection refused');
        $client->getBalance();
    }

    // ── Constructor validation ───────────────────────────

    public function testEmptyApiKeyThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new GoSmsClient('');
    }
}
