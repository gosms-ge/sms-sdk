# Changelog

All notable changes to the GoSMS.ge PHP SDK will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

Planned as **1.1.0**.

### Added

- **Blacklist (opt-out) API**: `blacklistCheck()`, `blacklistList()`, `blacklistAdd()` and `blacklistRemove()` for `/api/public/blacklist`, plus `blacklistIterate()`, a generator that follows `nextCursor` across all pages. These endpoints authenticate with the `X-Api-Key` header only (the key is never sent in the body or query).
- **Blacklist response classes** (`GoSmsGe\SmsSDK\Response`): `BlacklistCheckResponse`, `BlacklistCheckResult`, `BlacklistListResponse`, `BlacklistListItem`, `BlacklistWriteResponse`, `BlacklistEntryResult` (with `STATUS_*` constants).
- **New exceptions**: `BlacklistDeleteLimitException` (117), `ServiceUnavailableException` (118, retryable), `PermissionDeniedException` (119).
- Client-side limits (`GoSmsClient::BLACKLIST_*` constants) are validated before sending and throw `\InvalidArgumentException`.
- **OTP Rate Limit Headers**: `sendOtp()` and `verifyOtp()` now return rate limit information via the `rateLimitInfo` property on `SendOtpResponse` and `VerifyOtpResponse`.
- **`RateLimitInfo` class** (`GoSmsGe\SmsSDK\Response\RateLimitInfo`): New response class with `limit`, `remaining`, and `retryAfter` properties, extracted from `X-RateLimit-Limit`, `X-RateLimit-Remaining`, and `Retry-After` response headers.
- **`retryAfter` on `ApiException`**: When the API returns error codes `109` (TooManyRequests) or `110` (AccountLocked), `getRetryAfter()` returns the lockout duration in seconds.

### Changed

- Internal `send()` method now extracts rate limit headers from HTTP responses (no public API impact for non-OTP methods).
