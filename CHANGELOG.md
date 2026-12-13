# Changelog

All notable changes to the GoSMS.ge PHP SDK will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **OTP Rate Limit Headers**: `sendOtp()` and `verifyOtp()` now return rate limit information via the `rateLimitInfo` property on `SendOtpResponse` and `VerifyOtpResponse`.
- **`RateLimitInfo` class** (`GoSmsGe\SmsSDK\Response\RateLimitInfo`): New response class with `limit`, `remaining`, and `retryAfter` properties, extracted from `X-RateLimit-Limit`, `X-RateLimit-Remaining`, and `Retry-After` response headers.
- **`retryAfter` on `ApiException`**: When the API returns error codes `109` (TooManyRequests) or `110` (AccountLocked), `getRetryAfter()` returns the lockout duration in seconds.

### Fixed

- **HTTP errors are no longer returned as successful responses.** A non-2xx response without an `errorCode` (e.g. a JSON `404 {"success":false}` from a wrong URL, or a 502 from a proxy) used to be parsed as success, so `getBalance()` returned `balance = 0`. Such responses now throw the new `GoSmsGe\SmsSDK\Exception\HttpException`, which has `getStatusCode()`, `getReasonPhrase()`, `getResponseBody()` (truncated, API key masked) and `isRetryable()` (5xx/429). A 2xx body that is not a JSON object also throws `HttpException` instead of failing later or returning zero-filled models. `HttpException` extends `NetworkException`, which is no longer `final`, so existing `catch (NetworkException)` blocks still catch it. Callers that relied on getting a zeroed model back for these responses will now get an exception, which is intended. Responses with an `errorCode` still map to the same `ApiException` subclasses as before.

### Changed

- Internal `send()` method now extracts rate limit headers from HTTP responses (no public API impact for non-OTP methods).
