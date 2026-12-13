<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Tests\Unit;

use GoSmsGe\SmsSDK\Exception\HttpException;
use GoSmsGe\SmsSDK\Exception\InvalidApiKeyException;
use GoSmsGe\SmsSDK\Exception\NetworkException;
use GoSmsGe\SmsSDK\Exception\TooManyRequestsException;
use GoSmsGe\SmsSDK\GoSmsClient;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

class HttpErrorTest extends TestCase
{
    private const API_KEY = 'secret-key+/=';

    /**
     * @param array<string, string> $headers
     */
    private function createClient(int $status, string $body, array $headers = []): GoSmsClient
    {
        $mock = new MockClient();
        $mock->addResponse(new Response($status, $headers, $body));
        $factory = new Psr17Factory();

        return new GoSmsClient(self::API_KEY, 'https://api.gosms.ge', $mock, $factory, $factory);
    }

    private function captureHttpException(GoSmsClient $client): HttpException
    {
        try {
            $client->getBalance();
        } catch (HttpException $e) {
            return $e;
        }
        $this->fail('Expected HttpException');
    }

    /**
     * @dataProvider httpErrorProvider
     */
    public function testNon2xxOrInvalidBodyThrowsHttpException(
        int $status,
        string $body,
        string $reason,
        bool $retryable
    ): void {
        $e = $this->captureHttpException($this->createClient($status, $body));

        $this->assertInstanceOf(NetworkException::class, $e, 'HttpException stays catchable as NetworkException');
        $this->assertSame($status, $e->getStatusCode());
        $this->assertSame($status, $e->getCode());
        $this->assertSame($reason, $e->getReasonPhrase());
        $this->assertSame($body, $e->getResponseBody());
        $this->assertSame($retryable, $e->isRetryable());
        $this->assertStringContainsString('GET https://api.gosms.ge/api/sms-balance?api_key=***', $e->getMessage());
        $this->assertStringNotContainsString('secret-key', $e->getMessage());
    }

    /**
     * @return array<string, array{int, string, string, bool}>
     */
    public static function httpErrorProvider(): array
    {
        return [
            '404 JSON without errorCode' => [
                404, '{"error":{"code":404,"message":"Endpoint not found"},"success":false}', 'Not Found', false,
            ],
            '404 HTML'                   => [404, '<html><body>Not Found</body></html>', 'Not Found', false],
            '502 empty body'             => [502, '', 'Bad Gateway', true],
            '500 JSON without errorCode' => [500, '{"message":"internal error"}', 'Internal Server Error', true],
            '200 invalid JSON'           => [200, '<html>502 Bad Gateway</html>', 'OK', false],
            '200 JSON scalar'            => [200, '42', 'OK', false],
            '200 empty JSON list'        => [200, '[]', 'OK', false],
            '200 JSON list'              => [200, '[42]', 'OK', false],
        ];
    }

    public function testMessageDescribesTheFailure(): void
    {
        $e = $this->captureHttpException($this->createClient(404, '{"success":false}'));
        $this->assertStringStartsWith('HTTP 404 Not Found without a GoSMS error code', $e->getMessage());

        $e = $this->captureHttpException($this->createClient(200, 'not json'));
        $this->assertStringStartsWith('Invalid JSON response from API', $e->getMessage());
    }

    public function testBodyIsTruncatedAndApiKeyMasked(): void
    {
        $body = 'echo ' . self::API_KEY . ' ' . str_repeat('x', 1000);
        $e = $this->captureHttpException($this->createClient(500, $body));

        $this->assertStringNotContainsString(self::API_KEY, $e->getResponseBody());
        $this->assertStringStartsWith('echo *** x', $e->getResponseBody());
        $this->assertSame(HttpException::BODY_LIMIT + 3, strlen($e->getResponseBody()));
    }

    /**
     * @dataProvider keyFormProvider
     */
    public function testApiKeyMaskedInEveryEncoding(string $form): void
    {
        $body = '{"echo":"' . $form . '"} ' . str_repeat('x', HttpException::BODY_LIMIT - 30) . $form;
        $e = $this->captureHttpException($this->createClient(502, $body));

        foreach (self::keyFormProvider() as [$leak]) {
            $this->assertStringNotContainsString($leak, $e->getResponseBody());
            $this->assertStringNotContainsString($leak, $e->getMessage());
        }
        $this->assertStringNotContainsString('secret-key', $e->getResponseBody(), 'no partial key after truncation');
        $this->assertStringStartsWith('{"echo":"***"}', $e->getResponseBody());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function keyFormProvider(): array
    {
        return [
            'raw'          => [self::API_KEY],                     // secret-key+/=
            'urlencode'    => [urlencode(self::API_KEY)],          // secret-key%2B%2F%3D
            'rawurlencode' => [rawurlencode(self::API_KEY)],
            'json-escaped' => [substr((string) json_encode(self::API_KEY), 1, -1)], // secret-key+\/=
        ];
    }

    public function testEmptyJsonObjectIsStillAccepted(): void
    {
        $response = $this->createClient(200, ' {}')->getBalance();

        $this->assertFalse($response->success);
    }

    public function testErrorCodeStillMapsRegardlessOfStatus(): void
    {
        $client = $this->createClient(400, (string) json_encode([
            'errorCode' => 100,
            'message'   => 'Invalid or missing API key',
        ]));

        $this->expectException(InvalidApiKeyException::class);
        $client->getBalance();
    }

    public function testErrorCodeOn5xxStillMaps(): void
    {
        $client = $this->createClient(500, (string) json_encode(['errorCode' => 100, 'message' => 'x']));

        $this->expectException(InvalidApiKeyException::class);
        $client->getBalance();
    }

    public function test429WithRetryAfterUnchanged(): void
    {
        $client = $this->createClient(
            429,
            (string) json_encode(['errorCode' => 109, 'message' => 'Too many OTP requests']),
            ['Retry-After' => '30']
        );

        try {
            $client->sendOtp('995555123456');
            $this->fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException $e) {
            $this->assertSame(109, $e->getErrorCode());
            $this->assertSame(30, $e->getRetryAfter());
        }
    }

    public function testSuccessUnchanged(): void
    {
        $client = $this->createClient(200, (string) json_encode(['success' => true, 'balance' => 5000]));

        $response = $client->getBalance();

        $this->assertTrue($response->success);
        $this->assertSame(5000, $response->balance);
    }
}
