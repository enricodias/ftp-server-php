<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;
use enricodias\FtpServer\Node\NodeTransferInstruction;
use PHPUnit\Framework\TestCase;

final class NodeTransferInstructionTest extends TestCase
{
    public function testItRoundTripsAProceedInstructionThroughArray(): void
    {
        $instruction = new NodeTransferInstruction('RETR', '/report.txt', 10, 'tester', '203.0.113.10', true);

        $restored = NodeTransferInstruction::fromArray($instruction->toArray());

        $this->assertSame('RETR', $restored->getOperation());
        $this->assertSame('/report.txt', $restored->getPath());
        $this->assertSame(10, $restored->getOffset());
        $this->assertSame('tester', $restored->getUserIdentifier());
        $this->assertSame('203.0.113.10', $restored->getClientIp());
        $this->assertTrue($restored->shouldValidateClientIp());
        $this->assertFalse($restored->isForward());
    }

    public function testItRoundTripsAForwardInstructionThroughArray(): void
    {
        $instruction = new NodeTransferInstruction('STOR', '/upload.txt', 0, 'tester', '203.0.113.10', false, 'node-b');

        $restored = NodeTransferInstruction::fromArray($instruction->toArray());

        $this->assertTrue($restored->isForward());
        $this->assertSame('node-b', $restored->getTargetNodeId());
    }

    public function testConstructorRejectsAnUnsupportedOperation(): void
    {
        $this->expectException(InvalidNodeMessageException::class);

        new NodeTransferInstruction('BOGUS', '/report.txt', 0, 'tester', '203.0.113.10', false);
    }

    public function testGetTargetNodeIdThrowsWhenTheInstructionIsNotAForward(): void
    {
        $instruction = new NodeTransferInstruction('RETR', '/report.txt', 0, 'tester', '203.0.113.10', false);

        $this->expectException(\LogicException::class);

        $instruction->getTargetNodeId();
    }

    public function testWithoutForwardingStripsTheTargetNode(): void
    {
        $instruction = new NodeTransferInstruction('RETR', '/report.txt', 0, 'tester', '203.0.113.10', false, 'node-b');

        $stripped = $instruction->withoutForwarding();

        $this->assertFalse($stripped->isForward());
    }

    /**
     * @dataProvider missingFieldProvider
     */
    public function testFromArrayRejectsMissingFields(string $missingKey): void
    {
        $data = (new NodeTransferInstruction('RETR', '/report.txt', 0, 'tester', '203.0.113.10', false))->toArray();

        unset($data[$missingKey]);

        $this->expectException(InvalidNodeMessageException::class);

        NodeTransferInstruction::fromArray($data);
    }

    public function missingFieldProvider(): array
    {
        return [
            'type'               => ['type'],
            'operation'          => ['operation'],
            'path'               => ['path'],
            'offset'             => ['offset'],
            'user_identifier'    => ['user_identifier'],
            'client_ip'          => ['client_ip'],
            'validate_client_ip' => ['validate_client_ip'],
        ];
    }

    public function testFromArrayRejectsAnUnsupportedType(): void
    {
        $data = (new NodeTransferInstruction('RETR', '/report.txt', 0, 'tester', '203.0.113.10', false))->toArray();
        $data['type'] = 'bogus';

        $this->expectException(InvalidNodeMessageException::class);

        NodeTransferInstruction::fromArray($data);
    }

    public function testFromArrayRejectsAForwardWithoutATargetNode(): void
    {
        $data = (new NodeTransferInstruction('RETR', '/report.txt', 0, 'tester', '203.0.113.10', false))->toArray();
        $data['type'] = 'forward';
        // target_node_id stays null, same as toArray() produces for a non-forward instruction.

        $this->expectException(InvalidNodeMessageException::class);

        NodeTransferInstruction::fromArray($data);
    }
}
