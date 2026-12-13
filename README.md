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

### Blacklist (Opt-Out List)

Manage your organization's blacklist — numbers that opted out of your SMS.

> **Authentication:** unlike the other endpoints, the blacklist endpoints take the
> API key **only** in the `X-Api-Key` header. The SDK does this for you; it never
> sends `api_key` in the body or query for these methods. Your API key also needs
> the blacklist **read** / **write** / **delete** permission (error `119` otherwise).

#### Check numbers

```php
$response = $client->blacklistCheck(['995555123456', '555000111']);

foreach ($response->results as $r) {
    $r->input;   // number as you sent it
    $r->number;  // normalized number (null when invalid)
    $r->blocked; // true = opted out, SMS would be blocked
    $r->invalid; // true = not a valid phone number
}

// Only opt-outs for one short code
$response = $client->blacklistCheck(['995555123456'], '4010');
```

Without a short code, an opt-out for *any* short code blocks the number — the same
rule `sendSms()` / `sendBulkSms()` apply. Max 1000 numbers per call.

#### List / sync

The list endpoint is a change feed ordered by `updatedAt`. Without `updatedSince`
it returns current entries only (a snapshot); with `updatedSince` it returns entries
changed at or after that time, including removed ones (`deleted = true`), so you can
keep a local copy in sync. The bound is inclusive.

```php
// One page
$page = $client->blacklistList(
    null,                    // destinationAddr: null = all, '' = only entries WITHOUT a short code, '4010' = that short code
    null,                    // number prefix
    '2026-12-01T00:00:00Z',  // updatedSince (RFC 3339, or an updatedAt value from this API)
    null,                    // cursor (nextCursor from the previous page)
    500                      // limit, 1-500 (default 100)
);

$page->items;      // BlacklistListItem[]: number, destinationAddr, createdAt, updatedAt, deleted
$page->nextCursor; // '' on the last page
$page->hasMore();  // bool

// All pages, fetched lazily. An opt-out belongs to a (number, short code) pair,
// so key your local copy by both. Removing one short code's opt-out must not
// unblock a number that is still opted out for another short code.
foreach ($client->blacklistIterate(null, null, $lastUpdatedAt) as $item) {
    $key = $item->number . '|' . ($item->destinationAddr ?? ''); // '' = no short code
    if ($item->deleted) {
        unset($optOuts[$key]);   // only this (number, short code) opt-out was removed
    } else {
        $optOuts[$key] = $item;
    }
    $lastUpdatedAt = $item->updatedAt; // start the next sync from here
}

// "Is this number blocked for any short code?" (the rule sendSms() applies)
$isBlockedAnywhere = function (string $number) use ($optOuts): bool {
    foreach ($optOuts as $item) {
        if ($item->number === $number) {
            return true;
        }
    }
    return false;
};
```

#### Add numbers

```php
use GoSmsGe\SmsSDK\Response\BlacklistEntryResult;

$response = $client->blacklistAdd([
    '995555123456',                                            // all short codes
    ['number' => '995555654321', 'destinationAddr' => '4010'], // one short code
]);

foreach ($response->results as $r) {
    $r->status; // 'added' | 'exists' | 'invalid' (see BlacklistEntryResult::STATUS_*)
    $r->error;  // reason when status is 'invalid'
}
```

Max 1000 entries per call.

#### Remove numbers

> **Warning:** removing a number lets your SMS — including advertising — reach that
> person again. Only remove numbers that have opted back in.

```php
$response = $client->blacklistRemove(['995555123456']);

$response->results[0]->status; // 'removed' | 'not_found' | 'invalid'
```

Requires the **delete** permission, which only a GoSMS admin can enable for your key.
Limits: 100 entries per call and 1000 removals per API key per day (Tbilisi time);
over the daily limit the SDK throws `BlacklistDeleteLimitException` (code `117`).

## Error Handling

Client-side validation errors (e.g. an empty number list, or more items than the
API allows) throw `\InvalidArgumentException` before any request is sent.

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
    echo $e->getErrorCode();    // int (100-119)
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
| 113 | `InvalidNoSmsNumberException` | Invalid noSmsNumber / destinationAddr parameter |
| 117 | `BlacklistDeleteLimitException` | Daily blacklist delete limit reached for this API key |
| 118 | `ServiceUnavailableException` | Too many requests or temporarily unavailable — retry later |
| 119 | `PermissionDeniedException` | API key lacks the required blacklist permission |

## User-Agent

Every request sends `User-Agent: gosms-php-sdk/<version> php/<PHP_VERSION>` (see `GoSmsClient::VERSION`) so GoSMS can see which SDK version you use.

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
