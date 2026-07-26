<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelExchange;
use enricodias\FtpServer\Node\NodeChannelServer;
use enricodias\FtpServer\Node\NodeTransferRequest;
use enricodias\FtpServer\Node\NodeTransferResponse;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\EventLoop\Loop;
use React\Socket\Connector;

final class NodeChannelTest extends TestCase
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

    public function testARemoteRetrRequestBrokersAWorkingDownload(): void
    {
        $config = $this->buildConfig(21301);
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'hello from the storage node');

        $this->server = new NodeChannelServer($config, new InMemoryFileReader($filesystem), new InMemoryFileWriter($filesystem), new NullLogger());
        $this->server->listen();

        $client = new NodeChannelClient($config);
        $request = new NodeTransferRequest('RETR', '/report.txt', 0, 'test', '127.0.0.1', false);

        $downloaded = '';
        $completed = null;

        $client->request($config->getNode('node-b'), $request)->then(function (NodeChannelExchange $exchange) use (&$downloaded, &$completed): void {
            $exchange->awaitResponse()->then(function (NodeTransferResponse $response) use (&$downloaded): void {
                (new Connector())->connect($response->getHost() . ':' . $response->getPort())->then(function ($dataConnection) use (&$downloaded): void {
                    $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                        $downloaded .= $chunk;
                    });
                });
            });

            $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
                $completed = $success;
                Loop::get()->stop();
            });
        });

        Loop::get()->addTimer(5, function (): void {
            Loop::get()->stop();
        });

        Loop::get()->run();

        $this->assertSame('hello from the storage node', $downloaded);
        $this->assertTrue($completed);
    }

    public function testARemoteStorRequestBrokersAWorkingUpload(): void
    {
        $config = $this->buildConfig(21302);
        $filesystem = new InMemoryFilesystem();

        $this->server = new NodeChannelServer($config, new InMemoryFileReader($filesystem), new InMemoryFileWriter($filesystem), new NullLogger());
        $this->server->listen();

        $client = new NodeChannelClient($config);
        $request = new NodeTransferRequest('STOR', '/upload.txt', 0, 'test', '127.0.0.1', false);

        $completed = null;

        $client->request($config->getNode('node-b'), $request)->then(function (NodeChannelExchange $exchange) use (&$completed): void {
            $exchange->awaitResponse()->then(function (NodeTransferResponse $response): void {
                (new Connector())->connect($response->getHost() . ':' . $response->getPort())->then(function ($dataConnection): void {
                    $dataConnection->end('uploaded via the node channel');
                });
            });

            $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
                $completed = $success;
                Loop::get()->stop();
            });
        });

        Loop::get()->addTimer(5, function (): void {
            Loop::get()->stop();
        });

        Loop::get()->run();

        $this->assertTrue($completed);
        $this->assertSame('uploaded via the node channel', $filesystem->readContent('/upload.txt'));
    }

    public function testAnInvalidSharedSecretIsRejected(): void
    {
        $config = $this->buildConfig(21303);
        $filesystem = new InMemoryFilesystem();

        $this->server = new NodeChannelServer($config, new InMemoryFileReader($filesystem), new InMemoryFileWriter($filesystem), new NullLogger());
        $this->server->listen();

        $wrongSecretConfig = $this->buildConfig(21303, 'a-different-secret');
        $client = new NodeChannelClient($wrongSecretConfig);
        $request = new NodeTransferRequest('RETR', '/report.txt', 0, 'test', '127.0.0.1', false);

        $rejected = false;

        $client->request($config->getNode('node-b'), $request)->then(
            function () use (&$rejected): void {
                $rejected = false;
                Loop::get()->stop();
            },
            function () use (&$rejected): void {
                $rejected = true;
                Loop::get()->stop();
            }
        );

        Loop::get()->addTimer(5, function (): void {
            Loop::get()->stop();
        });

        Loop::get()->run();

        $this->assertTrue($rejected);
    }

    public function testAConnectionFromAnUnlistedIpIsRejected(): void
    {
        $config = new Config(
            21304,
            new PortRange(50000, 50100),
            $this->tls(),
            'node-x',
            21804,
            [
                new ClusterNode('node-x', '203.0.113.50'),
                new ClusterNode('node-y', '203.0.113.51'),
            ],
            'shared-secret'
        );

        $filesystem = new InMemoryFilesystem();
        $this->server = new NodeChannelServer($config, new InMemoryFileReader($filesystem), new InMemoryFileWriter($filesystem), new NullLogger());
        $this->server->listen();

        // The client dials 127.0.0.1 directly (not through the server's own
        // configured node list, which deliberately does not include it), to
        // simulate a connection from an IP the allowlist does not trust.
        $client = new NodeChannelClient($config);
        $unlistedTarget = new ClusterNode('node-z', '127.0.0.1');
        $request = new NodeTransferRequest('RETR', '/report.txt', 0, 'test', '127.0.0.1', false);

        $rejected = false;

        $client->request($unlistedTarget, $request)->then(
            function () use (&$rejected): void {
                $rejected = false;
                Loop::get()->stop();
            },
            function () use (&$rejected): void {
                $rejected = true;
                Loop::get()->stop();
            }
        );

        Loop::get()->addTimer(5, function (): void {
            Loop::get()->stop();
        });

        Loop::get()->run();

        $this->assertTrue($rejected);
    }

    private function buildConfig(int $nodeChannelPort, string $sharedSecret = 'shared-secret'): Config
    {
        return new Config(
            $nodeChannelPort + 1000,
            new PortRange(50000, 50100),
            $this->tls(),
            'node-a',
            $nodeChannelPort,
            [
                new ClusterNode('node-a', '127.0.0.1'),
                new ClusterNode('node-b', '127.0.0.1'),
            ],
            $sharedSecret
        );
    }

    private function tls(): TlsCertificate
    {
        return new TlsCertificate(
            \dirname(__DIR__) . '/Support/certs/node.crt',
            \dirname(__DIR__) . '/Support/certs/node.key'
        );
    }
}
