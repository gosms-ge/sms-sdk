<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK;

use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\HttpException;
use GoSmsGe\SmsSDK\Exception\NetworkException;
use GoSmsGe\SmsSDK\HttpClient\HttpClientFactory;
use GoSmsGe\SmsSDK\Response\BalanceResponse;
use GoSmsGe\SmsSDK\Response\CheckSmsResponse;
use GoSmsGe\SmsSDK\Response\CreateSenderResponse;
use GoSmsGe\SmsSDK\Response\RateLimitInfo;
use GoSmsGe\SmsSDK\Response\SendBulkSmsResponse;
use GoSmsGe\SmsSDK\Response\SendOtpResponse;
use GoSmsGe\SmsSDK\Response\SendSmsResponse;
use GoSmsGe\SmsSDK\Response\VerifyOtpResponse;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class GoSmsClient
{
    /** @var Config */
    private $config;

    /** @var ClientInterface */
    private $httpClient;

    /** @var RequestFactoryInterface */
    private $requestFactory;

    /** @var StreamFactoryInterface */
    private $streamFactory;

    public function __construct(
        string $apiKey,
        string $baseUrl = 'https://api.gosms.ge',
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null
    ) {
        $this->config = new Config($apiKey, $baseUrl);
        $this->httpClient = $httpClient ?? HttpClientFactory::createClient();
        $this->requestFactory = $requestFactory ?? HttpClientFactory::createRequestFactory();
        $this->streamFactory = $streamFactory ?? HttpClientFactory::createStreamFactory();
    }

    /**
     * Send a single SMS message.
     *
     * @throws ApiException On API error (codes 100, 101, 102, 103, 105)
     * @throws NetworkException On transport failure
     */
    public function sendSms(string $from, string $to, string $text, bool $urgent = false): SendSmsResponse
    {
        $result = $this->post('/api/sendsms', [
            'api_key' => $this->config->getApiKey(),
            'from'    => $from,
            'to'      => $to,
            'text'    => $text,
            'urgent'  => $urgent,
        ]);

        return SendSmsResponse::fromArray($result['data']);
    }

    /**
     * Send a bulk SMS to multiple recipients (max 1000).
     *
     * @param string[] $to Array of phone numbers
     * @throws ApiException On API error (codes 100, 101, 102, 103, 113)
     * @throws NetworkException On transport failure
     */
    public function sendBulkSms(
        string $from,
        array $to,
        string $text,
        bool $urgent = false,
        string $noSmsNumber = ''
    ): SendBulkSmsResponse {
        $payload = [
            'api_key' => $this->config->getApiKey(),
            'from'    => $from,
            'to'      => array_values($to),
            'text'    => $text,
            'urgent'  => $urgent,
        ];

        if ($noSmsNumber !== '') {
            $payload['noSmsNumber'] = $noSmsNumber;
        }

        $result = $this->post('/api/sendbulk', $payload);

        return SendBulkSmsResponse::fromArray($result['data']);
    }

    /**
     * Check SMS delivery status.
     *
     * @throws ApiException On API error (codes 100, 103, 104)
     * @throws NetworkException On transport failure
     */
    public function checkSms(int $messageId): CheckSmsResponse
    {
        $result = $this->get('/api/checksms', [
            'api_key'   => $this->config->getApiKey(),
            'messageId' => $messageId,
        ]);

        return CheckSmsResponse::fromArray($result['data']);
    }

    /**
     * Check SMS balance.
     *
     * @throws ApiException On API error (code 100)
     * @throws NetworkException On transport failure
     */
    public function getBalance(): BalanceResponse
    {
        $result = $this->get('/api/sms-balance', [
            'api_key' => $this->config->getApiKey(),
        ]);

        return BalanceResponse::fromArray($result['data']);
    }

    /**
     * Send OTP to a phone number.
     *
     * @throws ApiException On API error (codes 100, 101, 102, 103, 105, 106, 108, 109, 110)
     * @throws NetworkException On transport failure
     */
    public function sendOtp(string $phone): SendOtpResponse
    {
        $result = $this->post('/api/otp/send', [
            'api_key' => $this->config->getApiKey(),
            'phone'   => $phone,
        ]);

        $response = SendOtpResponse::fromArray($result['data']);
        $response->rateLimitInfo = RateLimitInfo::fromHeaders($result['headers']);

        return $response;
    }

    /**
     * Verify an OTP code.
     *
     * Note: A wrong OTP code returns success=false, verify=false (not an exception).
     * Exceptions are thrown only for locked accounts (110), expired OTPs (111),
     * and already-used OTPs (112).
     *
     * @throws ApiException On API error (codes 100, 103, 105, 110, 111, 112)
     * @throws NetworkException On transport failure
     */
    public function verifyOtp(string $phone, string $hash, string $code): VerifyOtpResponse
    {
        $result = $this->post('/api/otp/verify', [
            'api_key' => $this->config->getApiKey(),
            'phone'   => $phone,
            'hash'    => $hash,
            'code'    => $code,
        ]);

        $response = VerifyOtpResponse::fromArray($result['data']);
        $response->rateLimitInfo = RateLimitInfo::fromHeaders($result['headers']);

        return $response;
    }

    /**
     * Create (register) a new sender name.
     *
     * @throws ApiException On API error (codes 100, 103, 107, 108)
     * @throws NetworkException On transport failure
     */
    public function createSender(string $name): CreateSenderResponse
    {
        $result = $this->post('/api/sender', [
            'api_key' => $this->config->getApiKey(),
            'name'    => $name,
        ]);

        return CreateSenderResponse::fromArray($result['data']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{data: array<string, mixed>, headers: array<string, string|null>}
     */
    private function post(string $path, array $payload): array
    {
        $uri = $this->config->getBaseUrl() . $path;
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        $request = $this->requestFactory
            ->createRequest('POST', $uri)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streamFactory->createStream($body));

        return $this->send($request);
    }

    /**
     * @param array<string, mixed> $params
     * @return array{data: array<string, mixed>, headers: array<string, string|null>}
     */
    private function get(string $path, array $params): array
    {
        $uri = $this->config->getBaseUrl() . $path . '?' . http_build_query($params);

        $request = $this->requestFactory
            ->createRequest('GET', $uri)
            ->withHeader('Accept', 'application/json');

        return $this->send($request);
    }

    /**
     * Execute the HTTP request, decode the JSON response, and handle errors.
     *
     * @return array{data: array<string, mixed>, headers: array<string, string|null>}
     * @throws ApiException When the API returns an errorCode (any HTTP status)
     * @throws HttpException On a non-2xx status without an errorCode, or a body that is not a JSON object
     * @throws NetworkException On transport failure
     */
    private function send(RequestInterface $request): array
    {
        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new NetworkException($e->getMessage(), 0, $e);
        }

        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $jsonError = json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : null;

        $headers = [
            'X-RateLimit-Limit'     => $response->getHeaderLine('X-RateLimit-Limit') ?: null,
            'X-RateLimit-Remaining' => $response->getHeaderLine('X-RateLimit-Remaining') ?: null,
            'Retry-After'           => $response->getHeaderLine('Retry-After') ?: null,
        ];

        if (is_array($data) && isset($data['errorCode'])) {
            $exception = ApiException::fromErrorCode(
                (int) $data['errorCode'],
                (string) ($data['message'] ?? 'Unknown error')
            );
            if ($headers['Retry-After'] !== null) {
                $exception->setRetryAfter((int) $headers['Retry-After']);
            }
            throw $exception;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw $this->httpException($request, $response->getReasonPhrase(), $status, $body, sprintf(
                'HTTP %d %s without a GoSMS error code',
                $status,
                $response->getReasonPhrase()
            ));
        }

        if ($jsonError !== null) {
            throw $this->httpException($request, $response->getReasonPhrase(), $status, $body,
                'Invalid JSON response from API: ' . $jsonError);
        }

        // json_decode(..., true) returns an array for both objects and lists, so
        // check that the body really is a JSON object: `[]` or `[42]` must not
        // turn into a zero-filled model. (array_is_list() needs PHP 8.1 and
        // would also reject an object like {"0": 1}.)
        if (!is_array($data) || substr(ltrim($body), 0, 1) !== '{') {
            throw $this->httpException($request, $response->getReasonPhrase(), $status, $body,
                'Invalid JSON response from API: expected an object');
        }

        return ['data' => $data, 'headers' => $headers];
    }

    private function httpException(
        RequestInterface $request,
        string $reasonPhrase,
        int $status,
        string $body,
        string $message
    ): HttpException {
        $uri = $this->maskApiKey((string) $request->getUri());

        // Mask before HttpException truncates the body, so a key cut in half can't leak.
        return new HttpException(
            $this->maskApiKey(sprintf('%s (%s %s)', $message, $request->getMethod(), $uri)),
            $status,
            $reasonPhrase,
            $this->maskApiKey($body)
        );
    }

    /**
     * Replace the API key in its raw, URL-encoded and JSON-escaped forms with "***".
     */
    private function maskApiKey(string $text): string
    {
        $apiKey = $this->config->getApiKey();
        $forms = [
            urlencode($apiKey),
            rawurlencode($apiKey),
            substr((string) json_encode($apiKey), 1, -1),
            substr((string) json_encode($apiKey, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1),
            $apiKey,
        ];
        $forms = array_values(array_unique(array_filter($forms, static function (string $form): bool {
            return $form !== '';
        })));
        // Longest first, so a shorter form never leaves part of a longer one behind.
        usort($forms, static function (string $a, string $b): int {
            return strlen($b) - strlen($a);
        });

        return str_replace($forms, '***', $text);
    }
}
