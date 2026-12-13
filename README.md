# GoSMS.ge PHP SDK

[![Tests](https://github.com/gosms-ge/sms-sdk/actions/workflows/tests.yml/badge.svg)](https://github.com/gosms-ge/sms-sdk/actions/workflows/tests.yml)
[![Latest Stable Version](https://poser.pugx.org/gosms-ge/sms-sdk/v/stable)](https://packagist.org/packages/gosms-ge/sms-sdk)
[![License](https://poser.pugx.org/gosms-ge/sms-sdk/license)](https://packagist.org/packages/gosms-ge/sms-sdk)

Official PHP SDK for the [GoSMS.ge](https://gosms.ge) SMS Gateway API.

## Requirements

- PHP 7.4 or higher
- A PSR-18 HTTP client (e.g., Guzzle, Symfony HttpClient)
- A PSR-17 HTTP factory (e.g., nyholm/psr7, guzzlehttp/psr7)

## Installation

```bash
composer require gosms-ge/sms-sdk
```

You also need a PSR-18 HTTP client. If you don't have one:

```bash
composer require guzzlehttp/guzzle
```

Or with Symfony:

```bash
composer require symfony/http-client nyholm/psr7
```

## Quick Start

```php
<?php

use GoSmsGe\SmsSDK\GoSmsClient;

$client = new GoSmsClient('your-api-key');

// Send SMS
$response = $client->sendSms('MYBRAND', '995555123456', 'Hello!');
echo $response->messageId; // 12345
echo $response->balance;   // 4999
```

## Usage

### Send SMS

```php
$response = $client->sendSms('MYBRAND', '995555123456', 'Hello!');

// With urgent flag
$response = $client->sendSms('MYBRAND', '995555123456', 'Urgent!', true);

$response->success;       // bool
$response->messageId;     // int
$response->from;          // string
$response->to;            // string
$response->text;          // string
$response->sendAt;        // string (ISO 8601)
$response->balance;       // int
$response->encode;        // "default" or "Unicode"
$response->segment;       // int
$response->smsCharacters; // int
```

### Send Bulk SMS

```php
$response = $client->sendBulkSms(
    'MYBRAND',
    ['995555111111', '995555222222', '995555333333'],
    'Sale today!'
);

$response->totalCount;   // 3
$response->successCount; // 3
$response->failedCount;  // 0

foreach ($response->messages as $msg) {
    echo $msg->messageId . ' -> ' . $msg->to;
    if (!$msg->success) {
        echo ' FAILED: ' . $msg->error;
    }
}
```

### Check SMS Status

```php
$response = $client->checkSms(12345);

$response->status; // "IN_PROGRESS", "DELIVERED", "REJECTED", "EXPIRED", "QUEUE", "ENROUTE"
```

### Check Balance

```php
$response = $client->getBalance();

$response->balance; // 5000
```

### Send OTP

```php
$response = $client->sendOtp('995555123456');

$response->hash;    // "abc123..." — save this for verification
$response->balance; // 4999

// Rate limit info
if ($response->rateLimitInfo) {
    echo $response->rateLimitInfo->remaining; // 9
    echo $response->rateLimitInfo->limit;     // 10
}
```

### Verify OTP

```php
$response = $client->verifyOtp('995555123456', $hash, '1234');

if ($response->verify) {
    echo 'OTP verified!';
} else {
    echo 'Wrong code';
}

// Rate limit info
if ($response->rateLimitInfo) {
    echo $response->rateLimitInfo->remaining; // 8
}
```

> **Note:** A wrong OTP code returns `verify: false` without throwing an exception.
> Exceptions are thrown only for expired OTPs, already-used OTPs, and locked accounts.

### Create Sender

```php
$response = $client->createSender('NewBrand');

$response->success; // true
```

## Error Handling

All API errors throw specific exceptions that extend `ApiException`:

```php
use GoSmsGe\SmsSDK\Exception\ApiException;
use GoSmsGe\SmsSDK\Exception\HttpException;
use GoSmsGe\SmsSDK\Exception\InsufficientBalanceException;
use GoSmsGe\SmsSDK\Exception\InvalidPhoneException;
use GoSmsGe\SmsSDK\Exception\NetworkException;

try {
    $client->sendSms('MYBRAND', '995555123456', 'Hello!');
} catch (InsufficientBalanceException $e) {
    // Handle low balance
} catch (InvalidPhoneException $e) {
    // Handle bad phone number
} catch (ApiException $e) {
    // Catch-all for any API error
    echo $e->getErrorCode();    // int (100-113)
    echo $e->getErrorMessage(); // string
} catch (HttpException $e) {
    // The server answered without a GoSMS error code: e.g. 404 (wrong URL),
    // 502/503 from a proxy, or a body that is not JSON
    echo $e->getStatusCode();   // int, e.g. 404
    echo $e->getReasonPhrase(); // "Not Found"
    echo $e->getResponseBody(); // raw body, truncated to 500 bytes
    $e->isRetryable();          // true for 5xx and 429
} catch (NetworkException $e) {
    // Transport failure (connection refused, DNS, timeout)
}
```

`HttpException` extends `NetworkException`, so an existing `catch (NetworkException $e)` still catches it.
Catch it first if you need the status code. Any response that carries an `errorCode` always throws the
matching `ApiException` subclass, whatever its HTTP status.

### Rate Limit Errors

When OTP rate limits are exceeded, the exception includes `retryAfter` (seconds until lockout expires):

```php
use GoSmsGe\SmsSDK\Exception\TooManyRequestsException;
use GoSmsGe\SmsSDK\Exception\AccountLockedException;

try {
    $response = $client->sendOtp('995555123456');
} catch (TooManyRequestsException $e) {
    echo 'Too many attempts. Retry after ' . $e->getRetryAfter() . 's';
} catch (AccountLockedException $e) {
    echo 'Account locked. Retry after ' . $e->getRetryAfter() . 's';
}
```

### Error Code Reference

| Code | Exception | Description |
|------|-----------|-------------|
| 100 | `InvalidApiKeyException` | Invalid or missing API key |
| 101 | `InvalidSenderException` | Invalid sender name |
| 102 | `InsufficientBalanceException` | Not enough SMS balance |
| 103 | `InvalidParametersException` | Invalid parameters or message too long |
| 104 | `MessageNotFoundException` | Message ID not found |
| 105 | `InvalidPhoneException` | Invalid phone number format |
| 106 | `OtpFailedException` | Failed to generate/send OTP |
| 107 | `SenderExistsException` | Sender name already exists |
| 108 | `NotConfiguredException` | API token not configured for this operation |
| 109 | `TooManyRequestsException` | Too many OTP requests (rate limited) |
| 110 | `AccountLockedException` | Account locked (too many failed attempts) |
| 111 | `OtpExpiredException` | OTP code expired |
| 112 | `OtpAlreadyUsedException` | OTP code already used |
| 113 | `InvalidNoSmsNumberException` | Invalid noSmsNumber parameter |

## Custom HTTP Client

The SDK auto-detects your installed PSR-18 HTTP client. To provide a custom one:

```php
use GoSmsGe\SmsSDK\GoSmsClient;
use GuzzleHttp\Client as Guzzle;

$guzzle = new Guzzle(['timeout' => 10]);

$client = new GoSmsClient(
    'your-api-key',
    'https://api.gosms.ge',
    $guzzle
);
```

## Custom Base URL

```php
$client = new GoSmsClient('your-api-key', 'https://your-custom-endpoint.com');
```

## Laravel Integration

```php
// In AppServiceProvider::register()
$this->app->singleton(GoSmsClient::class, function () {
    return new GoSmsClient(config('services.gosms.api_key'));
});

// In your controller
public function send(GoSmsClient $gosms)
{
    $gosms->sendSms('MYBRAND', $request->phone, 'Your code is 1234');
}
```

## Phone Number Format

The API accepts Georgian mobile numbers in two formats:
- 9 digits starting with 5: `555123456`
- 12 digits with country code: `995555123456`

## SMS Limits

- **GSM-7 (default):** 160 chars per segment, max 918 chars (6 segments)
- **Unicode:** 70 chars per segment, max 402 chars (6 segments)
- Encoding is detected automatically by the API

## Development

Run the unit tests with `vendor/bin/phpunit`. Run the live smoke test with `scripts/smoke.sh source`. It makes one real `getBalance()` call with an invalid key and passes only on errorCode 100. `scripts/smoke.sh latest` or `scripts/smoke.sh 1.0.0` tests a Packagist release instead.

## License

MIT
