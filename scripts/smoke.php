<?php

/**
 * Live smoke test: one real getBalance() call to production with a deliberately
 * invalid API key. PASS only if the SDK throws an ApiException with errorCode 100.
 * That proves URL, HTTP method, encoding, response parsing and error mapping work.
 *
 * Usage: php scripts/smoke.php [path/to/vendor/autoload.php]
 * Env:   GOSMS_SMOKE_BASE_URL  override the base URL (default: the SDK's default)
 *
 * Needs no secrets and sends no SMS. Retries (3 attempts, 10s apart) only on
 * network errors and HTTP 5xx. Exit code 0 = PASS, 1 = FAIL.
 */

declare(strict_types=1);

use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\GoSmsClient;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

$autoload = $argv[1] ?? __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "FAIL: autoload file not found: $autoload\n");
    exit(1);
}
require $autoload;

/** Wraps the discovered PSR-18 client only to record the HTTP status for diagnostics/retry. */
final class RecordingClient implements ClientInterface
{
    /** @var ClientInterface */
    private $inner;

    /** @var ResponseInterface|null */
    public $lastResponse;

    /** @var RequestInterface|null */
    public $lastRequest;

    public function __construct(ClientInterface $inner)
    {
        $this->inner = $inner;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->lastRequest = $request;
        $this->lastResponse = null;
        $this->lastResponse = $this->inner->sendRequest($request);

        return $this->lastResponse;
    }
}

$apiKey = 'invalid-smoke-test-key';
$baseUrl = getenv('GOSMS_SMOKE_BASE_URL') ?: null;
$maxAttempts = 3;

$http = new RecordingClient(Psr18ClientDiscovery::find());
if ($baseUrl === null) {
    // Use the SDK's OWN default base URL, so a broken default fails the smoke test.
    // We have to pass the HTTP client positionally after $baseUrl, and PHP 7.4 has no
    // named arguments, so we pass the constructor's declared default value. That is
    // exactly what PHP would use if the argument were omitted.
    $baseUrl = (new \ReflectionParameter([GoSmsClient::class, '__construct'], 'baseUrl'))->getDefaultValue();
    echo 'Base URL: SDK default (' . var_export($baseUrl, true) . ")\n";
} else {
    echo "Base URL: GOSMS_SMOKE_BASE_URL ($baseUrl)\n";
}
$client = new GoSmsClient($apiKey, $baseUrl, $http);

$describe = static function () use ($http): string {
    $req = $http->lastRequest;
    $res = $http->lastResponse;
    $out = $req ? sprintf('%s %s', $req->getMethod(), preg_replace('/api_key=[^&]*/', 'api_key=***', (string) $req->getUri())) : 'no request sent';
    if ($res) {
        $body = (string) $res->getBody();
        $out .= sprintf(' -> HTTP %d, body: %s', $res->getStatusCode(), substr($body, 0, 300));
    } else {
        $out .= ' -> no HTTP response';
    }

    return $out;
};

echo 'SDK class: ' . GoSmsClient::class . ', HTTP client: ' . get_class(Psr18ClientDiscovery::find()) . "\n";

for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    $retryable = false;
    try {
        $response = $client->getBalance();
        echo "FAIL: getBalance() succeeded with an invalid key (balance=" . var_export($response->balance ?? null, true) . ")\n";
        // Older SDK versions (e.g. v1.0.0) return a model for an error status without an
        // errorCode, so check the recorded status: 5xx is retryable, anything else is not.
        $status = $http->lastResponse ? $http->lastResponse->getStatusCode() : 0;
        $retryable = $status >= 500;
    } catch (ApiException $e) {
        if ($e->getErrorCode() === 100) {
            echo "PASS: API returned errorCode 100 ({$e->getErrorMessage()})\n";
            echo '  ' . $describe() . "\n";
            exit(0);
        }
        echo "FAIL: expected errorCode 100, got {$e->getErrorCode()} ({$e->getErrorMessage()})\n";
        $status = $http->lastResponse ? $http->lastResponse->getStatusCode() : 0;
        $retryable = $status >= 500;
    } catch (\Throwable $e) {
        echo 'FAIL: ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        $status = $http->lastResponse ? $http->lastResponse->getStatusCode() : 0;
        // Network error (no response at all) or 5xx: retry. 404 / other 4xx / parse errors: don't.
        $retryable = $status === 0 || $status >= 500;
    }

    echo '  ' . $describe() . "\n";
    if (!$retryable || $attempt === $maxAttempts) {
        exit(1);
    }
    echo "  retryable (network error or 5xx), attempt $attempt/$maxAttempts, retrying in 10s...\n";
    sleep(10);
}
exit(1);
