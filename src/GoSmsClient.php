<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK;

use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\NetworkException;
use GoSmsGe\SmsSDK\HttpClient\HttpClientFactory;
use GoSmsGe\SmsSDK\Response\BalanceResponse;
use GoSmsGe\SmsSDK\Response\CheckSmsResponse;
use GoSmsGe\SmsSDK\Response\CreateSenderResponse;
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
        $data = $this->post('/api/sendsms', [
            'api_key' => $this->config->getApiKey(),
            'from'    => $from,
            'to'      => $to,
            'text'    => $text,
            'urgent'  => $urgent,
        ]);

        return SendSmsResponse::fromArray($data);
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

        $data = $this->post('/api/sendbulk', $payload);

        return SendBulkSmsResponse::fromArray($data);
    }

    /**
     * Check SMS delivery status.
     *
     * @throws ApiException On API error (codes 100, 103, 104)
     * @throws NetworkException On transport failure
     */
    public function checkSms(int $messageId): CheckSmsResponse
    {
        $data = $this->get('/api/checksms', [
            'api_key'   => $this->config->getApiKey(),
            'messageId' => $messageId,
        ]);

        return CheckSmsResponse::fromArray($data);
    }

    /**
     * Check SMS balance.
     *
     * @throws ApiException On API error (code 100)
     * @throws NetworkException On transport failure
     */
    public function getBalance(): BalanceResponse
    {
        $data = $this->get('/api/sms-balance', [
            'api_key' => $this->config->getApiKey(),
        ]);

        return BalanceResponse::fromArray($data);
    }

    /**
     * Send OTP to a phone number.
     *
     * @throws ApiException On API error (codes 100, 101, 102, 103, 105, 106, 108, 109, 110)
     * @throws NetworkException On transport failure
     */
    public function sendOtp(string $phone): SendOtpResponse
    {
        $data = $this->post('/api/otp/send', [
            'api_key' => $this->config->getApiKey(),
            'phone'   => $phone,
        ]);

        return SendOtpResponse::fromArray($data);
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
        $data = $this->post('/api/otp/verify', [
            'api_key' => $this->config->getApiKey(),
            'phone'   => $phone,
            'hash'    => $hash,
            'code'    => $code,
        ]);

        return VerifyOtpResponse::fromArray($data);
    }

    /**
     * Create (register) a new sender name.
     *
     * @throws ApiException On API error (codes 100, 103, 107, 108)
     * @throws NetworkException On transport failure
     */
    public function createSender(string $name): CreateSenderResponse
    {
        $data = $this->post('/api/sender', [
            'api_key' => $this->config->getApiKey(),
            'name'    => $name,
        ]);

        return CreateSenderResponse::fromArray($data);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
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
     * @return array<string, mixed>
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
     * @return array<string, mixed>
     * @throws ApiException When the API returns an errorCode
     * @throws NetworkException On transport or JSON decode failure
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

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new NetworkException(
                'Invalid JSON response from API: ' . json_last_error_msg()
            );
        }

        if (isset($data['errorCode'])) {
            throw ApiException::fromErrorCode(
                (int) $data['errorCode'],
                (string) ($data['message'] ?? 'Unknown error')
            );
        }

        return $data;
    }
}
