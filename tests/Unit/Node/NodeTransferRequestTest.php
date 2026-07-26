<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;
use enricodias\FtpServer\Node\NodeTransferRequest;
use PHPUnit\Framework\TestCase;

final class NodeTransferRequestTest extends TestCase
{
    public function testItRoundTripsThroughArray(): void
    {
        $request = new NodeTransferRequest('RETR', '/reports/q1.csv', 100, 'test', '203.0.113.50', true);

        $restored = NodeTransferRequest::fromArray($request->toArray());

        $this->assertSame('RETR', $restored->getOperation());
        $this->assertSame('/reports/q1.csv', $restored->getPath());
        $this->assertSame(100, $restored->getOffset());
        $this->assertSame('test', $restored->getUserIdentifier());
        $this->assertSame('203.0.113.50', $restored->getClientIp());
        $this->assertTrue($restored->shouldValidateClientIp());
    }

    /**
     * @dataProvider validOperationProvider
     */
    public function testItAcceptsValidOperations(string $operation): void
    {
        $request = new NodeTransferRequest($operation, '/file.txt', 0, 'test', '203.0.113.50', false);

        $this->assertSame($operation, $request->getOperation());
    }

    public function validOperationProvider(): array
    {
        return [
            'retr' => ['RETR'],
            'stor' => ['STOR'],
            'appe' => ['APPE'],
        ];
    }

    public function testItRejectsAnUnsupportedOperation(): void
    {
        $this->expectException(InvalidNodeMessageException::class);

        new NodeTransferRequest('DELE', '/file.txt', 0, 'test', '203.0.113.50', false);
    }

    /**
     * @dataProvider missingFieldProvider
     */
    public function testFromArrayRejectsMissingFields(string $missingKey): void
    {
        $data = [
            'operation' => 'RETR',
            'path' => '/file.txt',
            'offset' => 0,
            'user_identifier' => 'test',
            'client_ip' => '203.0.113.50',
            'validate_client_ip' => true,
        ];

        unset($data[$missingKey]);

        $this->expectException(InvalidNodeMessageException::class);

        NodeTransferRequest::fromArray($data);
    }

    public function missingFieldProvider(): array
    {
        return [
            'operation' => ['operation'],
            'path' => ['path'],
            'offset' => ['offset'],
            'user_identifier' => ['user_identifier'],
            'client_ip' => ['client_ip'],
            'validate_client_ip' => ['validate_client_ip'],
        ];
    }
}
