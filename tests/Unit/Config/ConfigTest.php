<?php

namespace enricodias\FtpServer\Tests\Unit\Config;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Exception\InvalidConfigException;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testASingleServerConfigDoesNotRequireTlsOrClustering(): void
    {
        $config = new Config(21, new PortRange(50000, 50100));

        $this->assertSame(21, $config->getMainPort());
        $this->assertFalse($config->isFtpsEnabled());
        $this->assertFalse($config->isClusteringEnabled());
        $this->assertNull($config->getTls());
        $this->assertNull($config->getNodeId());
        $this->assertNull($config->getNodeChannelPort());
        $this->assertNull($config->getSharedSecret());
        $this->assertNull($config->getLocalNode());
        $this->assertSame([], $config->getNodes());
    }

    public function testASingleServerConfigCanStillEnableFtps(): void
    {
        $config = new Config(21, new PortRange(50000, 50100), $this->validTls());

        $this->assertTrue($config->isFtpsEnabled());
        $this->assertFalse($config->isClusteringEnabled());
    }

    public function testAClusteredConfigExposesItsNodes(): void
    {
        $config = new Config(
            21,
            new PortRange(50000, 50100),
            $this->validTls(),
            'node-a',
            2121,
            $this->validNodes(),
            'shared-secret'
        );

        $this->assertTrue($config->isFtpsEnabled());
        $this->assertTrue($config->isClusteringEnabled());
        $this->assertSame('node-a', $config->getNodeId());
        $this->assertSame(2121, $config->getNodeChannelPort());
        $this->assertSame('shared-secret', $config->getSharedSecret());
        $this->assertSame('node-a', $config->getLocalNode()->getId());
        $this->assertSame('node-b', $config->getNode('node-b')->getId());
        $this->assertCount(2, $config->getNodes());
        $this->assertSame(10, $config->getNodeChannelTimeout());
    }

    public function testGetNodeThrowsForAnUnknownId(): void
    {
        $config = new Config(21, new PortRange(50000, 50100));

        $this->expectException(InvalidConfigException::class);

        $config->getNode('missing');
    }

    /**
     * @dataProvider invalidMainPortProvider
     */
    public function testItRejectsAnInvalidMainPort(int $mainPort): void
    {
        $this->expectException(InvalidConfigException::class);

        new Config($mainPort, new PortRange(50000, 50100));
    }

    public function invalidMainPortProvider(): array
    {
        return [
            'below range' => [0],
            'above range' => [65536],
            'inside passive range' => [50050],
        ];
    }

    /**
     * @dataProvider invalidTimeoutProvider
     */
    public function testItRejectsNonPositiveTimeouts(int $controlIdle, int $passiveListener, int $nodeChannel): void
    {
        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), null, null, null, [], null, $controlIdle, $passiveListener, $nodeChannel);
    }

    public function invalidTimeoutProvider(): array
    {
        return [
            'zero control idle timeout' => [0, 30, 10],
            'zero passive listener timeout' => [300, 0, 10],
            'zero node channel timeout' => [300, 30, 0],
        ];
    }

    /**
     * @dataProvider incompleteClusterArgsProvider
     */
    public function testItRejectsPartialClusterConfiguration(
        ?TlsCertificate $tls,
        ?string $nodeId,
        ?int $nodeChannelPort,
        array $nodes,
        ?string $sharedSecret
    ): void {
        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $tls, $nodeId, $nodeChannelPort, $nodes, $sharedSecret);
    }

    public function incompleteClusterArgsProvider(): array
    {
        return [
            'missing tls' => [null, 'node-a', 2121, $this->validNodes(), 'shared-secret'],
            'missing node id' => [$this->validTls(), null, 2121, $this->validNodes(), 'shared-secret'],
            'missing node channel port' => [$this->validTls(), 'node-a', null, $this->validNodes(), 'shared-secret'],
            'missing nodes' => [$this->validTls(), 'node-a', 2121, [], 'shared-secret'],
            'missing shared secret' => [$this->validTls(), 'node-a', 2121, $this->validNodes(), null],
        ];
    }

    public function testItRejectsANodeChannelPortEqualToTheMainPort(): void
    {
        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $this->validTls(), 'node-a', 21, $this->validNodes(), 'shared-secret');
    }

    public function testItRejectsANodeChannelPortInsideThePassiveRange(): void
    {
        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $this->validTls(), 'node-a', 50050, $this->validNodes(), 'shared-secret');
    }

    public function testItRejectsDuplicateNodeIds(): void
    {
        $nodes = [
            new ClusterNode('node-a', '203.0.113.10'),
            new ClusterNode('node-a', '203.0.113.11'),
        ];

        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $this->validTls(), 'node-a', 2121, $nodes, 'shared-secret');
    }

    public function testItRejectsALocalNodeIdThatIsNotInTheNodeList(): void
    {
        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $this->validTls(), 'node-c', 2121, $this->validNodes(), 'shared-secret');
    }

    public function testItRejectsANodeListContainingSomethingOtherThanClusterNode(): void
    {
        $nodes = [new ClusterNode('node-a', '203.0.113.10'), 'not-a-cluster-node'];

        $this->expectException(InvalidConfigException::class);

        new Config(21, new PortRange(50000, 50100), $this->validTls(), 'node-a', 2121, $nodes, 'shared-secret');
    }

    private function validTls(): TlsCertificate
    {
        return new TlsCertificate(
            __DIR__ . '/../../Support/certs/node.crt',
            __DIR__ . '/../../Support/certs/node.key'
        );
    }

    /**
     * @return ClusterNode[]
     */
    private function validNodes(): array
    {
        return [
            new ClusterNode('node-a', '203.0.113.10'),
            new ClusterNode('node-b', '203.0.113.11'),
        ];
    }
}
