<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK;

final class Config
{
    /** @var string */
    private $apiKey;

    /** @var string */
    private $baseUrl;

    public function __construct(string $apiKey, string $baseUrl = 'https://api.gosms.ge')
    {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('API key must not be empty');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }
}
