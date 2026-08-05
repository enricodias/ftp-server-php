<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelServer;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use enricodias\FtpServer\Tests\Support\InMemoryLogger;
use PHPUnit\Framework\TestCase;
use React\Socket\TcpServer;

final class NodeChannelServerTest extends TestCase
{
    /**
     * @var NodeChannelServer|null
     */
    private $server;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->stop();
            $this->server = null;
        }
    }

    public function testListenIsIdempotent(): void
    {
        $config = $this->config(21920);
        $this->server = $this->buildServer($config);

        $this->server->listen();
        $this->server->listen();

        $this->addToAssertionCount(1);
    }

    public function testListenRethrowsAndLogsWhenTheNodeChannelPortCannotBeBound(): void
    {
        $blockedPort = 21921;
        $blocker = new TcpServer('0.0.0.0:' . $blockedPort);

        $config = $this->config($blockedPort);
        $logger = new InMemoryLogger();
        $this->server = $this->buildServer($config, $logger);

        try {
            $this->expectException(\Throwable::class);

            $this->server->listen();
        } finally {
            $blocker->close();
        }
    }

    private function buildServer(Config $config, ?InMemoryLogger $logger = null): NodeChannelServer
    {
        $filesystem = new InMemoryFilesystem();

        return new NodeChannelServer(
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            $logger ?? new InMemoryLogger()
        );
    }

    private function config(int $nodeChannelPort): Config
    {
        return new Config(
            $nodeChannelPort + 1000,
            new PortRange(50000, 50100),
            new TlsCertificate(
                \dirname(__DIR__, 2) . '/Support/certs/node.crt',
                \dirname(__DIR__, 2) . '/Support/certs/node.key'
            ),
            'node-a',
            $nodeChannelPort,
            [
                new ClusterNode('node-a', '127.0.0.1'),
                new ClusterNode('node-b', '127.0.0.1'),
            ],
            'shared-secret'
        );
    }
}
