<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Exception;

/**
 * Too many requests or the service is temporarily unavailable (error code 118). Safe to retry later.
 */
final class ServiceUnavailableException extends ApiException
{
}
