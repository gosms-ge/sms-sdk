<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Tests\Integration;

use GoSmsGe\SmsSDK\GoSmsClient;
use GoSmsGe\SmsSDK\Response\BalanceResponse;
use PHPUnit\Framework\TestCase;

class GoSmsClientIntegrationTest extends TestCase
{
    /** @var GoSmsClient */
    private $client;

    protected function setUp(): void
    {
        $apiKey = getenv('GOSMS_API_KEY');
        if (!$apiKey) {
            $this->markTestSkipped('GOSMS_API_KEY not set');
        }

        $baseUrl = getenv('GOSMS_BASE_URL') ?: 'https://api.gosms.ge';
        $this->client = new GoSmsClient($apiKey, $baseUrl);
    }

    public function testGetBalance(): void
    {
        $response = $this->client->getBalance();

        $this->assertInstanceOf(BalanceResponse::class, $response);
        $this->assertTrue($response->success);
        $this->assertIsInt($response->balance);
    }
}
