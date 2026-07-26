<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;
use enricodias\FtpServer\Node\NodeTransferResponse;
use PHPUnit\Framework\TestCase;

final class NodeTransferResponseTest extends TestCase
{
    public function testItRoundTripsThroughArray(): void
    {
        $response = new NodeTransferResponse('203.0.113.11', 51234, 1234567890);

        $restored = NodeTransferResponse::fromArray($response->toArray());

        $this->assertSame('203.0.113.11', $restored->getHost());
        $this->assertSame(51234, $restored->getPort());
        $this->assertSame(1234567890, $restored->getExpiresAt());
    }

    /**
     * @dataProvider missingFieldProvider
     */
    public function testFromArrayRejectsMissingFields(string $missingKey): void
    {
        $data = ['host' => '203.0.113.11', 'port' => 51234, 'expires_at' => 1234567890];

        unset($data[$missingKey]);

        $this->expectException(InvalidNodeMessageException::class);

        NodeTransferResponse::fromArray($data);
    }

    public function missingFieldProvider(): array
    {
        return [
            'host' => ['host'],
            'port' => ['port'],
            'expires_at' => ['expires_at'],
        ];
    }
}
