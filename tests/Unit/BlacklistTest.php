<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Tests\Unit;

use GoSmsGe\SmsSDK\Exception\BlacklistDeleteLimitException;
use GoSmsGe\SmsSDK\Exception\InvalidParametersException;
use GoSmsGe\SmsSDK\Exception\PermissionDeniedException;
use GoSmsGe\SmsSDK\Exception\ServiceUnavailableException;
use GoSmsGe\SmsSDK\GoSmsClient;
use GoSmsGe\SmsSDK\Response\BlacklistCheckResponse;
use GoSmsGe\SmsSDK\Response\BlacklistEntryResult;
use GoSmsGe\SmsSDK\Response\BlacklistListItem;
use GoSmsGe\SmsSDK\Response\BlacklistListResponse;
use GoSmsGe\SmsSDK\Response\BlacklistWriteResponse;
use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class BlacklistTest extends TestCase
{
    private const API_KEY = 'test-api-key';

    /** @var MockClient */
    private $mock;

    /**
     * @param array<int, array{int, array<string, mixed>}> $responses [status, body] pairs, in order
     */
    private function createClient(array $responses): GoSmsClient
    {
        $this->mock = new MockClient();
        foreach ($responses as [$status, $body]) {
            $this->mock->addResponse(new Response($status, [], (string) json_encode($body)));
        }

        $factory = new Psr17Factory();

        return new GoSmsClient(self::API_KEY, 'https://api.gosms.ge', $this->mock, $factory, $factory);
    }

    private function lastRequest(): RequestInterface
    {
        $request = $this->mock->getLastRequest();
        $this->assertNotNull($request);

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonBody(RequestInterface $request): array
    {
        $body = (string) $request->getBody();
        $data = json_decode($body, true);
        $this->assertIsArray($data, 'request body is not JSON: ' . $body);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function queryParams(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $params);

        return $params;
    }

    private function assertKeyOnlyInHeader(RequestInterface $request): void
    {
        $this->assertSame(self::API_KEY, $request->getHeaderLine('X-Api-Key'));
        $this->assertStringNotContainsString('api_key', $request->getUri()->getQuery());
        $this->assertStringNotContainsString(self::API_KEY, $request->getUri()->getQuery());
        $this->assertStringNotContainsString('api_key', (string) $request->getBody());
        $this->assertStringNotContainsString(self::API_KEY, (string) $request->getBody());
    }

    // ── User-Agent ───────────────────────────────────────

    public function testUserAgentOnOldEndpointAndBlacklistEndpoint(): void
    {
        $client = $this->createClient([
            [200, ['success' => true, 'balance' => 10]],
            [200, ['success' => true, 'results' => []]],
        ]);

        $client->getBalance();
        $client->blacklistCheck(['995555123456']);

        $expected = 'gosms-php-sdk/' . GoSmsClient::VERSION . ' php/' . PHP_VERSION;
        $this->assertSame($expected, GoSmsClient::userAgent());
        $this->assertMatchesRegularExpression('#^gosms-php-sdk/\d+\.\d+\.\d+ php/\d+\.\d+\.\d+#', $expected);

        $requests = $this->mock->getRequests();
        $this->assertCount(2, $requests);
        $this->assertSame('/api/sms-balance', $requests[0]->getUri()->getPath());
        $this->assertSame([$expected], $requests[0]->getHeader('User-Agent'));
        $this->assertSame('/api/public/blacklist/check', $requests[1]->getUri()->getPath());
        $this->assertSame([$expected], $requests[1]->getHeader('User-Agent'));
    }

    public function testUserAgentFromRequestFactoryIsNotOverridden(): void
    {
        $this->mock = new MockClient();
        $this->mock->addResponse(new Response(200, [], (string) json_encode(['success' => true, 'balance' => 1])));
        $factory = new Psr17Factory();
        $requestFactory = new class($factory) implements \Psr\Http\Message\RequestFactoryInterface {
            /** @var Psr17Factory */
            private $inner;

            public function __construct(Psr17Factory $inner)
            {
                $this->inner = $inner;
            }

            public function createRequest(string $method, $uri): RequestInterface
            {
                return $this->inner->createRequest($method, $uri)->withHeader('User-Agent', 'my-app/2.0');
            }
        };
        $client = new GoSmsClient(self::API_KEY, 'https://api.gosms.ge', $this->mock, $requestFactory, $factory);

        $client->getBalance();

        $this->assertSame('my-app/2.0', $this->lastRequest()->getHeaderLine('User-Agent'));
    }

    // ── blacklistCheck ───────────────────────────────────

    public function testCheckSendsNumbersWithKeyOnlyInHeader(): void
    {
        $client = $this->createClient([[200, [
            'success' => true,
            'results' => [
                ['input' => '555123456', 'number' => '995555123456', 'blocked' => true],
                ['input' => '995555000000', 'number' => '995555000000', 'blocked' => false],
                ['input' => 'abc', 'blocked' => false, 'invalid' => true],
            ],
        ]]]);

        $response = $client->blacklistCheck(['555123456', '995555000000', 'abc']);

        $request = $this->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api/public/blacklist/check', $request->getUri()->getPath());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertKeyOnlyInHeader($request);
        $this->assertSame(['numbers' => ['555123456', '995555000000', 'abc']], $this->jsonBody($request));

        $this->assertInstanceOf(BlacklistCheckResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertCount(3, $response->results);
        $this->assertSame('995555123456', $response->results[0]->number);
        $this->assertTrue($response->results[0]->blocked);
        $this->assertFalse($response->results[0]->invalid);
        $this->assertFalse($response->results[1]->blocked);
        $this->assertTrue($response->results[2]->invalid);
        $this->assertNull($response->results[2]->number);
    }

    public function testCheckWithDestinationAddr(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'results' => []]]]);

        $client->blacklistCheck(['995555123456'], '4010');

        $this->assertSame(
            ['numbers' => ['995555123456'], 'destinationAddr' => '4010'],
            $this->jsonBody($this->lastRequest())
        );
    }

    public function testCheckRejectsEmptyList(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->blacklistCheck([]);
    }

    public function testCheckRejectsMoreThan1000Numbers(): void
    {
        $client = $this->createClient([]);

        try {
            $client->blacklistCheck(array_fill(0, 1001, '995555123456'));
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertCount(0, $this->mock->getRequests(), 'no request should be sent');
        }
    }

    public function testCheckAccepts1000Numbers(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'results' => []]]]);

        $client->blacklistCheck(array_fill(0, 1000, '995555123456'));

        $this->assertCount(1000, $this->jsonBody($this->lastRequest())['numbers']);
    }

    // ── blacklistList ────────────────────────────────────

    public function testListWithoutFiltersSendsNoQuery(): void
    {
        $client = $this->createClient([[200, [
            'success'    => true,
            'items'      => [
                [
                    'number'          => '995555123456',
                    'destinationAddr' => null,
                    'createdAt'       => '2026-12-01T10:00:00Z',
                    'updatedAt'       => '2026-12-01T10:00:00.123456Z',
                    'deleted'         => false,
                ],
                [
                    'number'          => '995555000000',
                    'destinationAddr' => '4010',
                    'createdAt'       => '2026-12-01T11:00:00Z',
                    'updatedAt'       => '2026-12-02T11:00:00Z',
                    'deleted'         => true,
                ],
            ],
            'nextCursor' => '',
        ]]]);

        $response = $client->blacklistList();

        $request = $this->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/api/public/blacklist', $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
        $this->assertKeyOnlyInHeader($request);

        $this->assertInstanceOf(BlacklistListResponse::class, $response);
        $this->assertFalse($response->hasMore());
        $this->assertCount(2, $response->items);
        $this->assertNull($response->items[0]->destinationAddr);
        $this->assertSame('2026-12-01T10:00:00.123456Z', $response->items[0]->updatedAt);
        $this->assertSame('4010', $response->items[1]->destinationAddr);
        $this->assertTrue($response->items[1]->deleted);
    }

    public function testListNullDestinationAddrOmitsParam(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'items' => [], 'nextCursor' => '']]]);

        $client->blacklistList(null, '99555');

        $query = $this->lastRequest()->getUri()->getQuery();
        $this->assertStringNotContainsString('destinationAddr', $query);
        $this->assertSame(['number' => '99555'], $this->queryParams($this->lastRequest()));
    }

    public function testListEmptyDestinationAddrSendsEmptyParam(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'items' => [], 'nextCursor' => '']]]);

        $client->blacklistList('');

        $this->assertSame('destinationAddr=', $this->lastRequest()->getUri()->getQuery());
    }

    public function testListSendsAllParams(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'items' => [], 'nextCursor' => '']]]);

        $client->blacklistList('4010', '99555', '2026-12-01T10:00:00+04:00', 'abc==', 500);

        $this->assertSame([
            'destinationAddr' => '4010',
            'number'          => '99555',
            'updatedSince'    => '2026-12-01T10:00:00+04:00',
            'cursor'          => 'abc==',
            'limit'           => '500',
        ], $this->queryParams($this->lastRequest()));
    }

    /**
     * @dataProvider invalidLimitProvider
     */
    public function testListRejectsLimitOutOfRange(int $limit): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->blacklistList(null, null, null, null, $limit);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidLimitProvider(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'over 500' => [501]];
    }

    public function testListBadCursorPassesThroughApiError(): void
    {
        $client = $this->createClient([[400, ['errorCode' => 103, 'message' => 'invalid cursor']]]);

        $this->expectException(InvalidParametersException::class);
        $client->blacklistList(null, null, null, 'garbage');
    }

    public function testIterateFollowsCursorUntilEmpty(): void
    {
        $item = function (string $number): array {
            return [
                'number'          => $number,
                'destinationAddr' => null,
                'createdAt'       => '2026-12-01T10:00:00Z',
                'updatedAt'       => '2026-12-01T10:00:00Z',
                'deleted'         => false,
            ];
        };

        $client = $this->createClient([
            [200, ['success' => true, 'items' => [$item('1'), $item('2')], 'nextCursor' => 'c1']],
            [200, ['success' => true, 'items' => [$item('3')], 'nextCursor' => 'c2']],
            [200, ['success' => true, 'items' => [], 'nextCursor' => '']],
        ]);

        $numbers = [];
        foreach ($client->blacklistIterate('', null, '2026-12-01T00:00:00Z', 2) as $listItem) {
            $this->assertInstanceOf(BlacklistListItem::class, $listItem);
            $numbers[] = $listItem->number;
        }

        $this->assertSame(['1', '2', '3'], $numbers);

        $requests = $this->mock->getRequests();
        $this->assertCount(3, $requests);
        $this->assertArrayNotHasKey('cursor', $this->queryParams($requests[0]));
        $this->assertSame('c1', $this->queryParams($requests[1])['cursor']);
        $this->assertSame('c2', $this->queryParams($requests[2])['cursor']);
        foreach ($requests as $request) {
            $params = $this->queryParams($request);
            $this->assertSame('', $params['destinationAddr']);
            $this->assertSame('2026-12-01T00:00:00Z', $params['updatedSince']);
            $this->assertSame('2', $params['limit']);
            $this->assertKeyOnlyInHeader($request);
        }
    }

    public function testIterateIsLazy(): void
    {
        $client = $this->createClient([
            [200, ['success' => true, 'items' => [], 'nextCursor' => '']],
        ]);

        $generator = $client->blacklistIterate();
        $this->assertCount(0, $this->mock->getRequests());

        iterator_to_array($generator);
        $this->assertCount(1, $this->mock->getRequests());
    }

    // ── blacklistAdd ─────────────────────────────────────

    public function testAddNormalizesEntries(): void
    {
        $client = $this->createClient([[200, [
            'success' => true,
            'results' => [
                ['input' => '995555123456', 'number' => '995555123456', 'status' => 'added'],
                ['input' => '995555654321', 'number' => '995555654321', 'destinationAddr' => '4010', 'status' => 'exists'],
                ['input' => 'xx', 'status' => 'invalid', 'error' => 'invalid phone number'],
            ],
        ]]]);

        $response = $client->blacklistAdd([
            '995555123456',
            ['number' => '995555654321', 'destinationAddr' => '4010'],
            ['number' => 'xx'],
        ]);

        $request = $this->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api/public/blacklist', $request->getUri()->getPath());
        $this->assertKeyOnlyInHeader($request);
        $this->assertSame(['entries' => [
            ['number' => '995555123456'],
            ['number' => '995555654321', 'destinationAddr' => '4010'],
            ['number' => 'xx'],
        ]], $this->jsonBody($request));

        $this->assertInstanceOf(BlacklistWriteResponse::class, $response);
        $this->assertSame(BlacklistEntryResult::STATUS_ADDED, $response->results[0]->status);
        $this->assertNull($response->results[0]->destinationAddr);
        $this->assertSame(BlacklistEntryResult::STATUS_EXISTS, $response->results[1]->status);
        $this->assertSame('4010', $response->results[1]->destinationAddr);
        $this->assertSame(BlacklistEntryResult::STATUS_INVALID, $response->results[2]->status);
        $this->assertNull($response->results[2]->number);
        $this->assertSame('invalid phone number', $response->results[2]->error);
    }

    public function testAddRejectsEmptyAndOver1000(): void
    {
        $client = $this->createClient([]);

        foreach ([[], array_fill(0, 1001, '995555123456')] as $entries) {
            try {
                $client->blacklistAdd($entries);
                $this->fail('Expected InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('between 1 and 1000', $e->getMessage());
            }
        }
        $this->assertCount(0, $this->mock->getRequests());
    }

    public function testAddRejectsMalformedEntry(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('entries[1]');
        $client->blacklistAdd(['995555123456', ['destinationAddr' => '4010']]);
    }

    /**
     * @dataProvider invalidDestinationAddrProvider
     * @param mixed $destinationAddr
     */
    public function testAddRejectsNonStringDestinationAddr($destinationAddr, string $type): void
    {
        $client = $this->createClient([]);

        try {
            $client->blacklistAdd(['995555123456', ['number' => '995555654321', 'destinationAddr' => $destinationAddr]]);
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('entries[1]["destinationAddr"] must be a string or null, got ' . $type, $e->getMessage());
        }
        $this->assertCount(0, $this->mock->getRequests());
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidDestinationAddrProvider(): array
    {
        return [
            'array'    => [['4010'], 'array'],
            'stdClass' => [new \stdClass(), 'stdClass'],
            'int'      => [4010, 'integer'],
            'bool'     => [true, 'boolean'],
        ];
    }

    public function testRemoveRejectsNonStringDestinationAddr(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $client->blacklistRemove([['number' => '995555123456', 'destinationAddr' => ['x']]]);
    }

    public function testNullDestinationAddrIsOmitted(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'results' => []]]]);

        $client->blacklistAdd([['number' => '995555123456', 'destinationAddr' => null]]);

        $this->assertSame(['entries' => [['number' => '995555123456']]], $this->jsonBody($this->lastRequest()));
    }

    public function testAddPermissionDenied(): void
    {
        $client = $this->createClient([[400, [
            'errorCode' => 119,
            'message'   => 'API key lacks blacklist write permission',
        ]]]);

        try {
            $client->blacklistAdd(['995555123456']);
            $this->fail('Expected PermissionDeniedException');
        } catch (PermissionDeniedException $e) {
            $this->assertSame(119, $e->getErrorCode());
            $this->assertSame('API key lacks blacklist write permission', $e->getErrorMessage());
        }
    }

    // ── blacklistRemove ──────────────────────────────────

    public function testRemoveSendsDeleteWithJsonBody(): void
    {
        $client = $this->createClient([[200, [
            'success' => true,
            'results' => [
                ['input' => '995555123456', 'number' => '995555123456', 'status' => 'removed'],
                ['input' => '995555000000', 'number' => '995555000000', 'destinationAddr' => '4010', 'status' => 'not_found'],
            ],
        ]]]);

        $response = $client->blacklistRemove([
            '995555123456',
            ['number' => '995555000000', 'destinationAddr' => '4010'],
        ]);

        $request = $this->lastRequest();
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('/api/public/blacklist', $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertKeyOnlyInHeader($request);
        $this->assertSame(['entries' => [
            ['number' => '995555123456'],
            ['number' => '995555000000', 'destinationAddr' => '4010'],
        ]], $this->jsonBody($request));

        $this->assertSame(BlacklistEntryResult::STATUS_REMOVED, $response->results[0]->status);
        $this->assertSame(BlacklistEntryResult::STATUS_NOT_FOUND, $response->results[1]->status);
    }

    public function testRemoveLimitIs100(): void
    {
        $client = $this->createClient([[200, ['success' => true, 'results' => []]]]);

        $client->blacklistRemove(array_fill(0, 100, '995555123456'));
        $this->assertCount(1, $this->mock->getRequests());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('between 1 and 100');
        $client->blacklistRemove(array_fill(0, 101, '995555123456'));
    }

    public function testRemoveDailyLimitReached(): void
    {
        $client = $this->createClient([[400, ['errorCode' => 117, 'message' => 'daily delete limit reached']]]);

        $this->expectException(BlacklistDeleteLimitException::class);
        $client->blacklistRemove(['995555123456']);
    }

    public function testServiceUnavailableIsRetryableWithRetryAfter(): void
    {
        $this->mock = new MockClient();
        $this->mock->addResponse(new Response(
            429,
            ['Retry-After' => '5'],
            (string) json_encode(['errorCode' => 118, 'message' => 'too many requests'])
        ));
        $factory = new Psr17Factory();
        $client = new GoSmsClient(self::API_KEY, 'https://api.gosms.ge', $this->mock, $factory, $factory);

        try {
            $client->blacklistCheck(['995555123456']);
            $this->fail('Expected ServiceUnavailableException');
        } catch (ServiceUnavailableException $e) {
            $this->assertSame(118, $e->getErrorCode());
            $this->assertSame(5, $e->getRetryAfter());
        }
    }
}
