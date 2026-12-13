<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK;

use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\HttpException;
use GoSmsGe\SmsSDK\Exception\NetworkException;
use GoSmsGe\SmsSDK\HttpClient\HttpClientFactory;
use GoSmsGe\SmsSDK\Response\BalanceResponse;
use GoSmsGe\SmsSDK\Response\BlacklistCheckResponse;
use GoSmsGe\SmsSDK\Response\BlacklistListItem;
use GoSmsGe\SmsSDK\Response\BlacklistListResponse;
use GoSmsGe\SmsSDK\Response\BlacklistWriteResponse;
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
    /**
     * SDK version, sent in the User-Agent header.
     * Must be bumped to match the git tag before every release (Packagist versions come from tags).
     */
    public const VERSION = '1.1.0';

    /** Max numbers per blacklistCheck() call */
    public const BLACKLIST_CHECK_MAX = 1000;

    /** Max entries per blacklistAdd() call */
    public const BLACKLIST_ADD_MAX = 1000;

    /** Max entries per blacklistRemove() call */
    public const BLACKLIST_REMOVE_MAX = 100;

    /** Max page size for blacklistList() */
    public const BLACKLIST_LIST_MAX_LIMIT = 500;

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

    // ── Blacklist (opt-out) API ─────────────────────────
    //
    // Unlike every other endpoint, the blacklist endpoints take the API key
    // ONLY in the X-Api-Key header. Sending api_key in the body or query is
    // rejected by the API (error 100), so these methods never do.

    /**
     * Check whether numbers are on your organization's blacklist (opt-out list).
     *
     * Without $destinationAddr, an opt-out for any short code blocks the
     * number — the same rule sendSms()/sendBulkSms() apply.
     *
     * Example:
     *
     *     $response = $client->blacklistCheck(['995555123456', '555000111']);
     *     foreach ($response->results as $r) {
     *         if ($r->invalid) { continue; }
     *         echo $r->number . ($r->blocked ? ' is opted out' : ' can receive SMS');
     *     }
     *
     * @param string[]    $numbers         1–1000 phone numbers
     * @param string|null $destinationAddr Only consider opt-outs for this short code (null = any)
     * @throws \InvalidArgumentException When $numbers is empty or has more than 1000 items
     * @throws ApiException On API error (codes 100, 102, 103, 113, 118, 119)
     * @throws NetworkException On transport failure
     */
    public function blacklistCheck(array $numbers, ?string $destinationAddr = null): BlacklistCheckResponse
    {
        $this->assertCount('numbers', $numbers, self::BLACKLIST_CHECK_MAX);

        $payload = ['numbers' => array_map('strval', array_values($numbers))];
        if ($destinationAddr !== null) {
            $payload['destinationAddr'] = $destinationAddr;
        }

        $result = $this->blacklistRequest('POST', '/api/public/blacklist/check', [], $payload);

        return BlacklistCheckResponse::fromArray($result['data']);
    }

    /**
     * Fetch one page of the blacklist change feed (for syncing a local copy).
     *
     * Entries are ordered by updatedAt, then id. Without $updatedSince only
     * current entries are returned; with it, entries changed at or after that
     * time, including removed ones (deleted=true). The bound is inclusive. Follow nextCursor until it is empty (or use
     * blacklistIterate()); start the next sync from the last seen updatedAt.
     *
     * $destinationAddr is tri-state:
     *  - null  → all entries (the parameter is not sent)
     *  - ''    → only entries WITHOUT a short code (sent as `destinationAddr=`)
     *  - '4010'→ only entries for that short code
     *
     * Example:
     *
     *     $cursor = null;
     *     do {
     *         $page = $client->blacklistList(null, null, $lastUpdatedAt, $cursor, 500);
     *         foreach ($page->items as $item) { ... }
     *         $cursor = $page->nextCursor;
     *     } while ($page->hasMore());
     *
     * @param string|null $destinationAddr Short code filter (see above)
     * @param string|null $number          Number prefix filter
     * @param string|null $updatedSince    RFC 3339 time, or an updatedAt value returned by this API
     * @param string|null $cursor          nextCursor from the previous page
     * @param int|null    $limit           Page size 1–500 (API default 100)
     * @throws \InvalidArgumentException When $limit is outside 1–500
     * @throws ApiException On API error (codes 100, 102, 103, 118, 119)
     * @throws NetworkException On transport failure
     */
    public function blacklistList(
        ?string $destinationAddr = null,
        ?string $number = null,
        ?string $updatedSince = null,
        ?string $cursor = null,
        ?int $limit = null
    ): BlacklistListResponse {
        if ($limit !== null && ($limit < 1 || $limit > self::BLACKLIST_LIST_MAX_LIMIT)) {
            throw new \InvalidArgumentException(
                sprintf('limit must be between 1 and %d, got %d', self::BLACKLIST_LIST_MAX_LIMIT, $limit)
            );
        }

        $query = [];
        if ($destinationAddr !== null) {
            $query['destinationAddr'] = $destinationAddr; // '' is kept: means "no short code"
        }
        if ($number !== null && $number !== '') {
            $query['number'] = $number;
        }
        if ($updatedSince !== null && $updatedSince !== '') {
            $query['updatedSince'] = $updatedSince;
        }
        if ($cursor !== null && $cursor !== '') {
            $query['cursor'] = $cursor;
        }
        if ($limit !== null) {
            $query['limit'] = $limit;
        }

        $result = $this->blacklistRequest('GET', '/api/public/blacklist', $query);

        return BlacklistListResponse::fromArray($result['data']);
    }

    /**
     * Iterate over every blacklist entry, fetching pages lazily until
     * nextCursor is empty. Takes the same filters as blacklistList().
     *
     * Example (incremental sync). An opt-out is per (number, short code), so
     * key the local copy by both. Removing one short code's opt-out must not
     * unblock a number that is still opted out for another short code:
     *
     *     foreach ($client->blacklistIterate(null, null, $lastUpdatedAt) as $item) {
     *         $key = $item->number . '|' . ($item->destinationAddr ?? '');
     *         if ($item->deleted) {
     *             unset($optOuts[$key]);
     *         } else {
     *             $optOuts[$key] = $item;
     *         }
     *         $lastUpdatedAt = $item->updatedAt;
     *     }
     *     // A number is blocked anywhere if any (number, *) key remains.
     *
     * @param int|null $limit Page size per request, 1–500
     * @return \Generator<int, BlacklistListItem>
     * @throws \InvalidArgumentException When $limit is outside 1–500
     * @throws ApiException On API error (codes 100, 102, 103, 118, 119)
     * @throws NetworkException On transport failure
     */
    public function blacklistIterate(
        ?string $destinationAddr = null,
        ?string $number = null,
        ?string $updatedSince = null,
        ?int $limit = null
    ): \Generator {
        $cursor = null;
        do {
            $page = $this->blacklistList($destinationAddr, $number, $updatedSince, $cursor, $limit);
            foreach ($page->items as $item) {
                yield $item;
            }
            $cursor = $page->nextCursor;
        } while ($page->hasMore());
    }

    /**
     * Add numbers to the blacklist (opt them out of your SMS).
     *
     * Each entry is either a phone number string (opt-out for every short code)
     * or an array ['number' => '...', 'destinationAddr' => '...'].
     *
     * Example:
     *
     *     $response = $client->blacklistAdd([
     *         '995555123456',
     *         ['number' => '995555654321', 'destinationAddr' => '4010'],
     *     ]);
     *     foreach ($response->results as $r) {
     *         echo $r->input . ': ' . $r->status; // added | exists | invalid
     *     }
     *
     * @param array<int, string|array{number: string, destinationAddr?: string}> $entries 1–1000 entries
     * @throws \InvalidArgumentException When $entries is empty, too long, or malformed
     * @throws ApiException On API error (codes 100, 102, 103, 118, 119)
     * @throws NetworkException On transport failure
     */
    public function blacklistAdd(array $entries): BlacklistWriteResponse
    {
        $payload = ['entries' => $this->normalizeBlacklistEntries($entries, self::BLACKLIST_ADD_MAX)];

        $result = $this->blacklistRequest('POST', '/api/public/blacklist', [], $payload);

        return BlacklistWriteResponse::fromArray($result['data']);
    }

    /**
     * Remove numbers from the blacklist.
     *
     * WARNING: removing a number lets your SMS (including advertising) reach
     * that person again. Only do this when the person has opted back in.
     *
     * Requires the "delete" permission on the API key, which only a GoSMS
     * admin can enable. Limits: 100 entries per request and 1000 removals
     * per API key per day (Tbilisi time) — error 117 when exceeded.
     *
     * Example:
     *
     *     $response = $client->blacklistRemove(['995555123456']);
     *     $response->results[0]->status; // removed | not_found | invalid
     *
     * @param array<int, string|array{number: string, destinationAddr?: string}> $entries 1–100 entries
     * @throws \InvalidArgumentException When $entries is empty, too long, or malformed
     * @throws ApiException On API error (codes 100, 102, 103, 117, 118, 119)
     * @throws NetworkException On transport failure
     */
    public function blacklistRemove(array $entries): BlacklistWriteResponse
    {
        $payload = ['entries' => $this->normalizeBlacklistEntries($entries, self::BLACKLIST_REMOVE_MAX)];

        $result = $this->blacklistRequest('DELETE', '/api/public/blacklist', [], $payload);

        return BlacklistWriteResponse::fromArray($result['data']);
    }

    /**
     * @param array<mixed> $items
     */
    private function assertCount(string $name, array $items, int $max): void
    {
        $count = count($items);
        if ($count < 1 || $count > $max) {
            throw new \InvalidArgumentException(
                sprintf('%s must contain between 1 and %d items, got %d', $name, $max, $count)
            );
        }
    }

    /**
     * @param array<mixed> $entries
     * @return array<int, array{number: string, destinationAddr?: string}>
     */
    private function normalizeBlacklistEntries(array $entries, int $max): array
    {
        $this->assertCount('entries', $entries, $max);

        $normalized = [];
        foreach (array_values($entries) as $i => $entry) {
            if (is_string($entry)) {
                $normalized[] = ['number' => $entry];
                continue;
            }
            if (!is_array($entry) || !isset($entry['number']) || !is_string($entry['number'])) {
                throw new \InvalidArgumentException(sprintf(
                    'entries[%d] must be a phone number string or an array with a string "number" key',
                    $i
                ));
            }
            $row = ['number' => $entry['number']];
            $destinationAddr = $entry['destinationAddr'] ?? null;
            if ($destinationAddr !== null && !is_string($destinationAddr)) {
                throw new \InvalidArgumentException(sprintf(
                    'entries[%d]["destinationAddr"] must be a string or null, got %s',
                    $i,
                    is_object($destinationAddr) ? get_class($destinationAddr) : gettype($destinationAddr)
                ));
            }
            if ($destinationAddr !== null) {
                $row['destinationAddr'] = $destinationAddr;
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    /**
     * Request a blacklist endpoint, authenticating with the X-Api-Key header
     * (never api_key in the body or query).
     *
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $payload JSON body (also sent on DELETE)
     * @return array{data: array<string, mixed>, headers: array<string, string|null>}
     */
    private function blacklistRequest(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        $uri = $this->config->getBaseUrl() . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->requestFactory
            ->createRequest($method, $uri)
            ->withHeader('X-Api-Key', $this->config->getApiKey())
            ->withHeader('Accept', 'application/json');

        if ($payload !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream(json_encode($payload, JSON_THROW_ON_ERROR)));
        }

        return $this->send($request);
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
     * The User-Agent sent with every request, e.g. "gosms-php-sdk/1.1.0 php/8.3.4".
     */
    public static function userAgent(): string
    {
        return 'gosms-php-sdk/' . self::VERSION . ' php/' . PHP_VERSION;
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
        // Identify the SDK, unless the request already carries a User-Agent
        // (e.g. one set by a custom request factory).
        if (!$request->hasHeader('User-Agent')) {
            $request = $request->withHeader('User-Agent', self::userAgent());
        }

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
