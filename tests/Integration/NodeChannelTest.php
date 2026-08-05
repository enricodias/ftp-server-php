<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelConnection;
use enricodias\FtpServer\Node\NodeChannelExchange;
use enricodias\FtpServer\Node\NodeChannelServer;
use enricodias\FtpServer\Node\NodeTransferInstruction;
use enricodias\FtpServer\Node\NodeTransferResponse;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use enricodias\FtpServer\Tests\Support\InMemoryLogger;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\EventLoop\Loop;
use React\Socket\Connector;
use React\Socket\TcpServer;

final class NodeChannelTest extends TestCase
{
    use RunsEventLoop;

    /**
     * @var NodeChannelServer|null
     */
    private $server;

    /**
     * @var NodeChannelServer|null
     */
    private $secondServer;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->stop();
            $this->server = null;
        }

        if ($this->secondServer !== null) {
            $this->secondServer->stop();
            $this->secondServer = null;
        }
    }

    public function testARemoteRetrRequestBrokersAWorkingDownload(): void
    {
        $config = $this->buildConfig(21301);
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'hello from the storage node');

        $this->server = $this->startServer($config, $filesystem);

        $client = new NodeChannelClient($config);
        $downloaded = '';
        $completed = null;

        $client->open($config->getNode('node-b'))->then(function (NodeChannelExchange $exchange) use (&$downloaded, &$completed): void {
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

            $exchange->sendInstruction(new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false));
        });

        $this->runLoopWithTimeout();

        $this->assertSame('hello from the storage node', $downloaded);
        $this->assertTrue($completed);
    }

    public function testARemoteRetrRequestWithProtPUsesAnEncryptedDataConnection(): void
    {
        $config = $this->buildConfig(21310);
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/secure-report.txt', 'hello over an encrypted data connection');

        $this->server = $this->startServer($config, $filesystem);

        $client = new NodeChannelClient($config);
        $downloaded = '';
        $completed = null;

        // A secure "open" request means the storage node wraps its
        // client-facing listener in SecureServer, so the client here
        // connects with the tls:// scheme, TLS-from-accept, rather than
        // the STARTTLS-style upgrade the control channel uses.
        $insecureTlsConnector = new Connector([
            'tls' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ]);

        $client->open($config->getNode('node-b'), true)->then(function (NodeChannelExchange $exchange) use (&$downloaded, &$completed, $insecureTlsConnector): void {
            $exchange->awaitResponse()->then(function (NodeTransferResponse $response) use (&$downloaded, $insecureTlsConnector): void {
                $insecureTlsConnector->connect('tls://' . $response->getHost() . ':' . $response->getPort())->then(function ($dataConnection) use (&$downloaded): void {
                    $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                        $downloaded .= $chunk;
                    });
                });
            });

            $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
                $completed = $success;
                Loop::get()->stop();
            });

            $exchange->sendInstruction(new NodeTransferInstruction('RETR', '/secure-report.txt', 0, 'test', '127.0.0.1', false));
        });

        $this->runLoopWithTimeout();

        $this->assertSame('hello over an encrypted data connection', $downloaded);
        $this->assertTrue($completed);
    }

    public function testARemoteStorRequestBrokersAWorkingUpload(): void
    {
        $config = $this->buildConfig(21302);
        $filesystem = new InMemoryFilesystem();

        $this->server = $this->startServer($config, $filesystem);

        $client = new NodeChannelClient($config);
        $completed = null;

        $client->open($config->getNode('node-b'))->then(function (NodeChannelExchange $exchange) use (&$completed): void {
            $exchange->awaitResponse()->then(function (NodeTransferResponse $response): void {
                (new Connector())->connect($response->getHost() . ':' . $response->getPort())->then(function ($dataConnection): void {
                    $dataConnection->end('uploaded via the node channel');
                });
            });

            $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
                $completed = $success;
                Loop::get()->stop();
            });

            $exchange->sendInstruction(new NodeTransferInstruction('STOR', '/upload.txt', 0, 'test', '127.0.0.1', false));
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($completed);
        $this->assertSame('uploaded via the node channel', $filesystem->readContent('/upload.txt'));
    }

    public function testARemoteListRequestReturnsTheDirectoryListing(): void
    {
        $config = $this->buildConfig(21305);
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'contents');

        $this->server = $this->startServer($config, $filesystem);

        $client = new NodeChannelClient($config);
        $listing = '';
        $completed = null;

        $client->open($config->getNode('node-b'))->then(function (NodeChannelExchange $exchange) use (&$listing, &$completed): void {
            $exchange->awaitResponse()->then(function (NodeTransferResponse $response) use (&$listing): void {
                (new Connector())->connect($response->getHost() . ':' . $response->getPort())->then(function ($dataConnection) use (&$listing): void {
                    $dataConnection->on('data', function (string $chunk) use (&$listing): void {
                        $listing .= $chunk;
                    });
                });
            });

            $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
                $completed = $success;
                Loop::get()->stop();
            });

            $exchange->sendInstruction(new NodeTransferInstruction('LIST', '/', 0, 'test', '127.0.0.1', false));
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($completed);
        $this->assertStringContainsString('report.txt', $listing);
    }

    public function testAGuessedNodeForwardsToTheRealOwner(): void
    {
        // node-b is the "real owner", a genuine, independently listening
        // server. node-a is the "guessed" node: rather than also binding a
        // second real TLS listener on the same shared port (which a single
        // machine cannot do twice), its NodeChannelConnection is
        // constructed directly against a FakeConnection standing in for
        // the inbound connection from the control node. This still
        // exercises node-a's real forwarding logic (its own NodeChannelClient
        // making a real call to node-b, and relaying real bytes), only the
        // "control node dials node-a" leg is simulated.
        $config = $this->buildConfig(21306);
        $ownerFilesystem = new InMemoryFilesystem();
        $ownerFilesystem->createFile('/report.txt', 'hello from the real owner');

        $this->server = $this->startServer($config, $ownerFilesystem);

        $guesserFilesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();
        $logger = new InMemoryLogger();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($guesserFilesystem),
            new InMemoryFileReader($guesserFilesystem),
            new InMemoryFileWriter($guesserFilesystem),
            new NodeChannelClient($config),
            $logger
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");

        $downloaded = '';
        $completed = false;

        Loop::get()->addTimer(0.5, function () use ($incoming, &$downloaded, &$completed): void {
            $opened = \json_decode(\rtrim($incoming->written, "\n"), true);
            $this->assertSame('opened', $opened['type']);

            (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function ($clientDataConnection) use ($incoming, &$downloaded, &$completed): void {
                $clientDataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                    $downloaded .= $chunk;
                });

                $clientDataConnection->on('close', function () use (&$completed): void {
                    $completed = true;
                    Loop::get()->stop();
                });

                $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false, 'node-b'))->toArray()) . "\n");
            });
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($completed);
        $this->assertSame('hello from the real owner', $downloaded);

        $forwardLogs = $logger->recordsContaining('forwarding');
        $this->assertCount(1, $forwardLogs);
        $this->assertSame([
            'client' => 'test',
            'operation' => 'RETR',
            'path' => '/report.txt',
            'target_node' => 'node-b',
        ], $forwardLogs[0]['context']);
    }

    public function testAnInvalidSharedSecretIsRejected(): void
    {
        $config = $this->buildConfig(21303);
        $filesystem = new InMemoryFilesystem();

        $this->server = $this->startServer($config, $filesystem);

        $wrongSecretConfig = $this->buildConfig(21303, 'a-different-secret');
        $client = new NodeChannelClient($wrongSecretConfig);

        $rejected = false;

        $client->open($config->getNode('node-b'))->then(
            function (NodeChannelExchange $exchange) use (&$rejected): void {
                $exchange->awaitResponse()->then(
                    function () use (&$rejected): void {
                        $rejected = false;
                        Loop::get()->stop();
                    },
                    function () use (&$rejected): void {
                        $rejected = true;
                        Loop::get()->stop();
                    }
                );
            },
            function (\Throwable $exception): void {
                // A rejection here means the TLS connect itself failed,
                // which is a different failure than "the server rejected
                // the bad secret", fail loudly with the real reason
                // instead of silently hanging to the backstop timeout.
                $this->fail('NodeChannelClient::open() itself failed: ' . $exception->getMessage());
            }
        );

        $this->runLoopWithTimeout();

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
        $this->server = $this->startServer($config, $filesystem);

        // The client dials 127.0.0.1 directly (not through the server's own
        // configured node list, which deliberately does not include it), to
        // simulate a connection from an IP the allowlist does not trust.
        $client = new NodeChannelClient($config);
        $unlistedTarget = new ClusterNode('node-z', '127.0.0.1');

        $rejected = false;

        $client->open($unlistedTarget)->then(
            function (NodeChannelExchange $exchange) use (&$rejected): void {
                $exchange->awaitResponse()->then(
                    function () use (&$rejected): void {
                        $rejected = false;
                        Loop::get()->stop();
                    },
                    function () use (&$rejected): void {
                        $rejected = true;
                        Loop::get()->stop();
                    }
                );
            },
            function (\Throwable $exception): void {
                $this->fail('NodeChannelClient::open() itself failed: ' . $exception->getMessage());
            }
        );

        $this->runLoopWithTimeout();

        $this->assertTrue($rejected);
    }

    public function testAMalformedMessageClosesTheConnection(): void
    {
        $config = $this->buildConfig(21307);
        $filesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();
        $logger = new InMemoryLogger();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            $logger
        );

        $incoming->receiveFromClient("not valid json\n");

        $this->assertTrue($incoming->closed);
        $this->assertSame('', $incoming->written);
        $this->assertCount(1, $logger->recordsContaining('malformed'));
    }

    public function testAMessageOtherThanOpenBeforeTheSecretIsVerifiedClosesTheConnection(): void
    {
        $config = $this->buildConfig(21308);
        $filesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'proceed']) . "\n");

        $this->assertTrue($incoming->closed);
        $this->assertSame('', $incoming->written);
    }

    public function testAPassiveListenerBindFailureEndsTheConnectionWithAnError(): void
    {
        $blockedPort = 51900;
        $blocker = new TcpServer('0.0.0.0:' . $blockedPort);

        $config = new Config(
            22309,
            new PortRange($blockedPort, $blockedPort),
            $this->tls(),
            'node-a',
            21309,
            [
                new ClusterNode('node-a', '127.0.0.1'),
                new ClusterNode('node-b', '127.0.0.1'),
            ],
            'shared-secret'
        );

        $filesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();

        try {
            new NodeChannelConnection(
                $incoming,
                $config,
                new InMemoryDirectoryReader($filesystem),
                new InMemoryFileReader($filesystem),
                new InMemoryFileWriter($filesystem),
                new NodeChannelClient($config),
                new NullLogger()
            );

            $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        } finally {
            $blocker->close();
        }

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"type":"error"', $incoming->written);
    }

    public function testAPassiveListenerTimeoutFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21311, 'shared-secret', 1);
        $filesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        // No client ever connects to the resulting listener, so its own
        // 1-second internal timeout (configured above) must fire and
        // finish this connection with failure on its own.
        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testAMalformedInstructionFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21312);
        $filesystem = new InMemoryFilesystem();
        $incoming = new FakeConnection();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        // "proceed" without any of the other required instruction fields.
        $incoming->receiveFromClient(\json_encode(['type' => 'proceed']) . "\n");

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testARetrStorageErrorFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21313);
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileReader->method('openReadStream')->willThrowException(new StorageOperationException('Storage backend unavailable.'));

        $filesystem = new InMemoryFilesystem();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            $fileReader,
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testAStorStorageErrorFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21314);
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->method('openWriteStream')->willThrowException(new StorageOperationException('Storage backend unavailable.'));

        $filesystem = new InMemoryFilesystem();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            $fileWriter,
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('STOR', '/upload.txt', 0, 'test', '127.0.0.1', false))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testAListDirectoryReadErrorFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21315);
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('list')->willThrowException(new StorageOperationException('Storage backend unavailable.'));

        $filesystem = new InMemoryFilesystem();

        new NodeChannelConnection(
            $incoming,
            $config,
            $directoryReader,
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('LIST', '/', 0, 'test', '127.0.0.1', false))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testAClientIpMismatchIsRejected(): void
    {
        $config = $this->buildConfig(21319);
        $incoming = new FakeConnection();
        $logger = new InMemoryLogger();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'contents');

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            $logger
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        // The data connection below actually comes from 127.0.0.1, but the
        // instruction claims the client that requested it was somewhere
        // else. The IP allowlisting a user's AuthResultInterface can opt into.
        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '203.0.113.99', true))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
        $this->assertCount(1, $logger->recordsContaining('client IP mismatch'));
    }

    public function testForwardingToAnUnknownNodeFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21316);
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $filesystem = new InMemoryFilesystem();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false, 'node-unknown'))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testForwardingToAnUnreachableNodeFinishesWithFailure(): void
    {
        // buildConfig()'s node list includes "node-b", but this test never
        // starts a server for it. The forward's own NodeChannelClient::open()
        // call will fail to connect at all.
        $config = $this->buildConfig(21317);
        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        $filesystem = new InMemoryFilesystem();

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false, 'node-b'))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    public function testForwardingRejectedByTheTargetNodeFinishesWithFailure(): void
    {
        $config = $this->buildConfig(21318);
        $filesystem = new InMemoryFilesystem();

        // node-b is real and reachable, but configured with a different
        // shared secret, so it will reject the forwarding node's onward
        // "open" request. The same rejection mechanism proven by
        // testAnInvalidSharedSecretIsRejected, here reached via forward()
        // instead of a client's own NodeChannelClient::open() call.
        $this->secondServer = $this->startServer($this->buildConfig(21318, 'a-different-secret'), $filesystem);

        $incoming = new FakeConnection();

        $incoming->on('close', function (): void {
            Loop::get()->stop();
        });

        new NodeChannelConnection(
            $incoming,
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );

        $incoming->receiveFromClient(\json_encode(['type' => 'open', 'secret' => 'shared-secret']) . "\n");
        $opened = \json_decode(\rtrim($incoming->written, "\n"), true);

        (new Connector())->connect('127.0.0.1:' . $opened['port'])->then(function () use ($incoming): void {
            $incoming->receiveFromClient(\json_encode((new NodeTransferInstruction('RETR', '/report.txt', 0, 'test', '127.0.0.1', false, 'node-b'))->toArray()) . "\n");
        });

        $this->runLoopWithTimeout();

        $this->assertTrue($incoming->closed);
        $this->assertStringContainsString('"success":false', $incoming->written);
    }

    private function startServer(Config $config, InMemoryFilesystem $filesystem): NodeChannelServer
    {
        $server = new NodeChannelServer(
            $config,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem),
            new NodeChannelClient($config),
            new NullLogger()
        );
        $server->listen();

        return $server;
    }

    private function buildConfig(int $nodeChannelPort, string $sharedSecret = 'shared-secret', int $passiveListenerTimeout = 10): Config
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
            $sharedSecret,
            300,
            // Deliberately smaller than RunsEventLoop's backstop:
            // if a listener genuinely never gets a data connection,
            // this must fire and clean itself up well inside this
            // test's own run, not leak a pending timer into whatever
            // test runs next on the shared event loop.
            $passiveListenerTimeout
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
