<?php

namespace enricodias\FtpServer\Tests\Unit\Config;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Exception\InvalidConfigException;
use PHPUnit\Framework\TestCase;

final class ClusterNodeTest extends TestCase
{
    public function testItStoresIdAndIp(): void
    {
        $node = new ClusterNode('node-a', '203.0.113.10');

        $this->assertSame('node-a', $node->getId());
        $this->assertSame('203.0.113.10', $node->getIp());
    }

    public function testItAcceptsIpv6(): void
    {
        $node = new ClusterNode('node-a', '2001:db8::1');

        $this->assertSame('2001:db8::1', $node->getIp());
    }

    public function testItRejectsAnEmptyId(): void
    {
        $this->expectException(InvalidConfigException::class);

        new ClusterNode('', '203.0.113.10');
    }

    /**
     * @dataProvider invalidIpProvider
     */
    public function testItRejectsAnInvalidIp(string $ip): void
    {
        $this->expectException(InvalidConfigException::class);

        new ClusterNode('node-a', $ip);
    }

    public function invalidIpProvider(): array
    {
        return [
            'empty string' => [''],
            'not an ip' => ['not-an-ip'],
            'incomplete ip' => ['203.0.113'],
            'hostname' => ['example.com'],
        ];
    }
}
