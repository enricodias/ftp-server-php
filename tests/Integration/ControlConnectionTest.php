<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Connection\ControlConnection;
use enricodias\FtpServer\Connection\PassiveChannelManager;
use enricodias\FtpServer\Connection\PassiveRouter;
use enricodias\FtpServer\Connection\TlsUpgrader;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelServer;
use enricodias\FtpServer\Node\NodePreferenceCache;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\Handler as Handler;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use enricodias\FtpServer\Tests\Support\InMemoryAuthenticator;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use enricodias\FtpServer\Tests\Support\InMemoryLogger;
use enricodias\FtpServer\Tests\Support\InMemoryUser;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use enricodias\FtpServer\Tests\Support\StaticFileLocator;
use enricodias\FtpServer\Tests\Support\StaticNodeLocation;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\EventLoop\Loop;
use React\Socket\Connector;
use React\Socket\TcpServer;

/**
 * Unit-style tests for ControlConnection's own error/edge-case paths,
 * the ones that don't need a full Server.
 * 
 * Constructs ControlConnection directly, mostly against a FakeConnection, 
 * mirroring the pattern already used for NodeChannelConnection in NodeChannelTest.
 */
final class ControlConnectionTest extends TestCase
{
    use RunsEventLoop;

    /**
     * @var NodeChannelServer[]
     */
    private $nodeServers = [];

    protected function tearDown(): void
    {
        foreach ($this->nodeServers as $server) {
            $server->stop();
        }

        $this->nodeServers = [];
    }

    public function testACommandLineExceedingTheMaxLengthClosesTheConnection(): void
    {
        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger
        );

        $connection->receiveFromClient(\str_repeat('A', 5000));

        $this->assertTrue($connection->closed);
        $this->assertStringContainsString('500 ', $connection->written);
        $this->assertCount(1, $logger->recordsContaining('exceeded maximum length'));
    }

    public function testAnUnhandledExceptionFromACommandHandlerIsLoggedAndReportedAsA451(): void
    {
        $throwingHandler = new class() implements CommandHandlerInterface {
            public function getVerbs(): array
            {
                return ['PWD'];
            }

            public function handle(Command $command, Session $session): Reply
            {
                throw new \RuntimeException('Simulated handler failure.');
            }
        };

        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        new ControlConnection(
            $connection,
            $this->commandProcessor([$throwingHandler]),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger
        );

        $connection->receiveFromClient("PWD\r\n");

        $this->assertFalse($connection->closed);
        $this->assertStringContainsString('451 ', $connection->written);
        $this->assertCount(1, $logger->recordsContaining('Unhandled exception'));
    }

    public function testAuthTlsAcceptedWithoutATlsUpgraderConfiguredClosesTheConnection(): void
    {
        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        new ControlConnection(
            $connection,
            // ftpsEnabled=true so AUTH TLS is accepted at the protocol
            // level, deliberately mismatched with the missing TlsUpgrader
            // below. A misconfiguration that should never happen via
            // Server (which always keeps the two in sync), but
            // ControlConnection defends against it independently.
            $this->commandProcessor([], true),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger,
            null,
            null,
            null
        );

        $connection->receiveFromClient("AUTH TLS\r\n");

        $this->assertTrue($connection->closed);
        $this->assertCount(1, $logger->recordsContaining('AUTH TLS accepted without'));
    }

    public function testAFailedTlsHandshakeClosesTheConnection(): void
    {
        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        new ControlConnection(
            $connection,
            $this->commandProcessor([], true),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger,
            null,
            // A real TlsUpgrader, but FakeConnection is not a real
            // React\Socket\Connection, so the upgrade rejects exactly
            // like a real handshake failure would.
            new TlsUpgrader($this->tls()),
            $this->tls()
        );

        $connection->receiveFromClient("AUTH TLS\r\n");

        $this->assertTrue($connection->closed);
        $this->assertCount(1, $logger->recordsContaining('TLS handshake failed'));
    }

    public function testAPassiveListenerBindFailureIsReportedAsA425(): void
    {
        $blockedPort = 51901;
        $blocker = new TcpServer('0.0.0.0:' . $blockedPort);

        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        try {
            new ControlConnection(
                $connection,
                $this->commandProcessor(),
                $this->dataCommandHandlers(),
                new PortRange($blockedPort, $blockedPort),
                10,
                300,
                $logger
            );

            $connection->receiveFromClient("USER tester\r\n");
            $connection->receiveFromClient("PASS secret\r\n");
            $connection->receiveFromClient("PASV\r\n");
        } finally {
            $blocker->close();
        }

        $this->assertStringContainsString('425 ', $connection->written);
        $this->assertCount(1, $logger->recordsContaining('Failed to open a passive data connection'));
    }

    public function testADataCommandWithoutLoggingInIsRejected(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger()
        );

        $connection->receiveFromClient("RETR /report.txt\r\n");

        $this->assertStringContainsString('530 ', $connection->written);
    }

    public function testPasvWithoutLoggingInIsRejected(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger()
        );

        $connection->receiveFromClient("PASV\r\n");

        $this->assertStringContainsString('530 ', $connection->written);
    }

    public function testADataCommandWithoutAPriorPasvIsRejected(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger()
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("RETR /report.txt\r\n");

        $this->assertStringContainsString('425 Use PASV first.', $connection->written);
    }

    public function testAClusteredDataCommandWithoutAFileNameIsRejected(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21600, StaticNodeLocation::local())
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("RETR\r\n");

        $this->assertStringContainsString('501 ', $connection->written);
    }

    public function testAClusteredDataCommandGuessedCorrectlyLocalIsServedDirectly(): void
    {
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'served locally in a clustered context');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers($filesystem),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21601, StaticNodeLocation::local())
        );

        $downloaded = '';

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $pasvReply = $this->lastReplyLine($connection->written);
        $port = $this->parsePasvPort($pasvReply);

        (new Connector())->connect('127.0.0.1:' . $port)->then(function ($dataConnection) use (&$downloaded, $connection): void {
            $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                $downloaded .= $chunk;
            });

            $dataConnection->on('close', function (): void {
                Loop::get()->stop();
            });

            $connection->receiveFromClient("RETR /report.txt\r\n");
        });

        $this->runLoopWithTimeout();

        $this->assertSame('served locally in a clustered context', $downloaded);
    }

    public function testAStalePreferredNodeFallsBackToALocalGuess(): void
    {
        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-unknown');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21602, StaticNodeLocation::local(), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->assertStringContainsString('227 ', $connection->written);

        // Nothing ever consumes this local listener; close explicitly so
        // its pending accept doesn't outlive this test on the shared loop.
        $connection->close();
    }

    public function testAClusteredDataCommandWithoutAnyPasvIsRejected(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21603, StaticNodeLocation::local())
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("RETR /report.txt\r\n");

        $this->assertStringContainsString('425 Use PASV first.', $connection->written);
    }

    public function testASecondClusteredDataCommandWithoutANewPasvIsRejected(): void
    {
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'contents');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers($filesystem),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21604, StaticNodeLocation::local())
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function () use ($connection): void {
            $connection->receiveFromClient("RETR /report.txt\r\n");
            // A second data command with no new PASV in between: the
            // listener from the one above was already consumed.
            $connection->receiveFromClient("RETR /report.txt\r\n");
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 Use PASV first.', $connection->written);
    }

    public function testAClusteredListInLocalModeIsServedDirectly(): void
    {
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'contents');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers($filesystem),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21605, StaticNodeLocation::local())
        );

        $listing = '';

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function ($dataConnection) use (&$listing, $connection): void {
            $dataConnection->on('data', function (string $chunk) use (&$listing): void {
                $listing .= $chunk;
            });

            $dataConnection->on('close', function (): void {
                Loop::get()->stop();
            });

            $connection->receiveFromClient("LIST\r\n");
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('report.txt', $listing);
    }

    public function testSendingADataCommandBeforeThePasvReplyArrivesIsRejected(): void
    {
        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21606, StaticNodeLocation::remote('node-b'), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        // Sent back-to-back, synchronously: the node channel's own "open"
        // request to node-b has not resolved yet (nothing is even
        // listening there in this test), so this must not crash.
        // It should be treated the same as never having sent PASV at all.
        $connection->receiveFromClient("PASV\r\n");
        $connection->receiveFromClient("RETR /report.txt\r\n");

        $this->assertStringContainsString('425 Use PASV first.', $connection->written);
    }

    public function testARemoteModeListCompletesSuccessfully(): void
    {
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'contents');
        $this->nodeServers[] = $this->startNodeB(21607, $filesystem);

        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            // validateClientIp=false: a real Connector-based client below
            // connects to node-b's brokered listener directly, from a
            // real 127.0.0.1 that will never match FakeConnection's fixed
            // fake remote address.
            $this->commandProcessor([], false, false),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21607, StaticNodeLocation::remote('node-b'), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '227 ', function () use ($connection): void {
            $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

            (new Connector())->connect('127.0.0.1:' . $port)->then(function ($dataConnection) use ($connection): void {
                $dataConnection->on('data', function (): void {
                    // The listing itself isn't the point of this test,
                    // just draining it so the transfer can complete.
                });

                $connection->receiveFromClient("LIST\r\n");
            });
        });

        $this->waitForReply($connection, '226 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('150 ', $connection->written);
        $this->assertStringContainsString('226 Directory send OK.', $connection->written);
    }

    public function testARemoteModeGuessedWrongNodeForwardsToTheRealOwner(): void
    {
        // Guessed node-b, but the file is actually local to node-a; node-b
        // will have to forward the already-connected client back to
        // node-a. NodeChannelServer always binds 0.0.0.0 (every local
        // interface, not just the IP configured for it), and Config uses
        // one nodeChannelPort shared by every node in the cluster, so on
        // a single test machine, node-b's own listener on that port
        // also answers for "node-a" at 127.0.0.1, and the forward loops
        // back and completes against node-b's own storage instead of
        // failing. That's a single-machine-test artifact, not something
        // achievable in a real multi-machine cluster, but it does mean
        // this test can wait for a real, deterministic 226 rather than
        // needing a genuinely unreachable second node (which isn't
        // possible to construct here at all, for the same reason).
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'served after node-b forwarded the request');
        $this->nodeServers[] = $this->startNodeB(21608, $filesystem);

        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');
        $logger = new InMemoryLogger();

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            // validateClientIp=false: the real client below connects to
            // node-b's brokered listener directly, from a real 127.0.0.1
            // that will never match FakeConnection's fixed fake address.
            $this->commandProcessor([], false, false),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger,
            $this->passiveRouter(21608, StaticNodeLocation::local(), $cache, $logger)
        );

        $downloaded = '';

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '227 ', function () use ($connection, &$downloaded): void {
            $pasvReply = $this->lastReplyLine($connection->written);
            $host = $this->parsePasvHost($pasvReply);
            $port = $this->parsePasvPort($pasvReply);

            (new Connector())->connect($host . ':' . $port)->then(function ($dataConnection) use (&$downloaded, $connection): void {
                $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                    $downloaded .= $chunk;
                });

                $connection->receiveFromClient("RETR /report.txt\r\n");
            });
        });

        $this->waitForReply($connection, '226 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertCount(1, $logger->recordsContaining('guessed the wrong node'));
        $this->assertSame('served after node-b forwarded the request', $downloaded);
    }

    public function testAClusteredLocalPasvBindFailureIsReportedAsA425(): void
    {
        $blockedPort = 51902;
        $blocker = new TcpServer('0.0.0.0:' . $blockedPort);

        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        try {
            new ControlConnection(
                $connection,
                $this->commandProcessor(),
                $this->dataCommandHandlers(),
                new PortRange(50000, 50100),
                10,
                300,
                $logger,
                $this->passiveRouter(21609, StaticNodeLocation::local(), null, $logger, new PortRange($blockedPort, $blockedPort))
            );

            $connection->receiveFromClient("USER tester\r\n");
            $connection->receiveFromClient("PASS secret\r\n");
            $connection->receiveFromClient("PASV\r\n");
        } finally {
            $blocker->close();
        }

        $this->assertStringContainsString('425 ', $connection->written);
        $this->assertCount(1, $logger->recordsContaining('Failed to open a local passive data connection'));
    }

    public function testARemoteModeNodeUnreachableRejectsPasv(): void
    {
        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        // node-b is never started, so the node channel's own "open" call
        // fails to connect at all.
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21610, StaticNodeLocation::remote('node-b'), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '425 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 ', $connection->written);
    }

    public function testARemoteModeNodeRejectsTheSecretRejectsPasv(): void
    {
        $this->nodeServers[] = $this->startNodeB(21611, new InMemoryFilesystem(), 'a-different-secret');

        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21611, StaticNodeLocation::remote('node-b'), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '425 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 ', $connection->written);
    }

    public function testRelayToAnUnknownNodeAbortsWithA451(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            // Guessed local, but the FileLocator claims the file is on a
            // node that is not even in the cluster's own config. 
            // An inconsistency the FileLocatorInterface implementation
            // should never produce, handled defensively anyway.
            $this->passiveRouter(21612, StaticNodeLocation::remote('node-unknown'))
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function () use ($connection): void {
            $connection->receiveFromClient("RETR /report.txt\r\n");
        });

        $this->waitForReply($connection, '451 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('451 ', $connection->written);
    }

    public function testRelayToAnUnreachableNodeAbortsWithA425(): void
    {
        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            // node-b is a known node, but nothing is listening there.
            $this->passiveRouter(21613, StaticNodeLocation::remote('node-b'))
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function () use ($connection): void {
            $connection->receiveFromClient("RETR /report.txt\r\n");
        });

        $this->waitForReply($connection, '425 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 ', $connection->written);
    }

    public function testRelayRejectedByTheTargetNodeAbortsWithA425(): void
    {
        $this->nodeServers[] = $this->startNodeB(21614, new InMemoryFilesystem(), 'a-different-secret');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21614, StaticNodeLocation::remote('node-b'))
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function () use ($connection): void {
            $connection->receiveFromClient("RETR /report.txt\r\n");
        });

        $this->waitForReply($connection, '425 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 ', $connection->written);
    }

    public function testRelaySucceedsAndStreamsTheRealOwnersFile(): void
    {
        $ownerFilesystem = new InMemoryFilesystem();
        $ownerFilesystem->createFile('/report.txt', 'streamed through a relay');
        $this->nodeServers[] = $this->startNodeB(21615, $ownerFilesystem);

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            // validateClientIp=false: the relay's own onward connection to
            // node-b comes from this machine's real loopback address, not
            // FakeConnection's fixed fake one.
            $this->commandProcessor([], false, false),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21615, StaticNodeLocation::remote('node-b'))
        );

        $downloaded = '';

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

        (new Connector())->connect('127.0.0.1:' . $port)->then(function ($dataConnection) use (&$downloaded, $connection): void {
            $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                $downloaded .= $chunk;
            });

            $connection->receiveFromClient("RETR /report.txt\r\n");
        });

        $this->waitForReply($connection, '226 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertSame('streamed through a relay', $downloaded);
        $this->assertStringContainsString('226 Transfer complete.', $connection->written);
    }

    public function testRelayAbortsWhenTheClientNeverConnectsToTheLocalPasvPort(): void
    {
        $config = $this->clusterConfig(21616);

        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            $logger,
            new PassiveRouter(
                $config,
                // A 1-second listener timeout, well under RunsEventLoop's
                // backstop: no client ever connects to this PASV port
                // below, so relay() must handle takePendingConnection()'s
                // promise itself rejecting, not just it being null.
                new PassiveChannelManager($config->getPassivePortRange(), 1, $config->getTls()),
                new NodeChannelClient($config),
                new NodePreferenceCache(),
                new StaticFileLocator(StaticNodeLocation::remote('node-b')),
                $logger
            )
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");
        $connection->receiveFromClient("RETR /report.txt\r\n");

        $this->waitForReply($connection, '425 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('425 ', $connection->written);
    }

    public function testARemoteModeConfirmedStorCompletesSuccessfully(): void
    {
        $filesystem = new InMemoryFilesystem();
        $this->nodeServers[] = $this->startNodeB(21617, $filesystem);

        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor([], false, false),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21617, StaticNodeLocation::remote('node-b'), $cache)
        );

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '227 ', function () use ($connection): void {
            $port = $this->parsePasvPort($this->lastReplyLine($connection->written));

            (new Connector())->connect('127.0.0.1:' . $port)->then(function ($dataConnection): void {
                $dataConnection->end('uploaded through the node channel');
            });

            $connection->receiveFromClient("STOR /upload.txt\r\n");
        });

        $this->waitForReply($connection, '226 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('150 Ok to send data.', $connection->written);
        $this->assertStringContainsString('226 Transfer complete.', $connection->written);
        $this->assertSame('uploaded through the node channel', $filesystem->readContent('/upload.txt'));
    }

    public function testARemoteModeConfirmedFailureReportsA426(): void
    {
        $this->nodeServers[] = $this->startNodeB(21618, new InMemoryFilesystem());

        $cache = new NodePreferenceCache();
        $cache->remember('tester', 'node-b');

        $connection = new FakeConnection();

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            300,
            new NullLogger(),
            $this->passiveRouter(21618, StaticNodeLocation::remote('node-b'), $cache)
        );
        // This test never opens a real data connection at all (the
        // storage node fails before one would matter), so no IP mismatch
        // is in play here despite the pattern above.

        $connection->receiveFromClient("USER tester\r\n");
        $connection->receiveFromClient("PASS secret\r\n");
        $connection->receiveFromClient("PASV\r\n");

        $this->waitForReply($connection, '227 ', function () use ($connection): void {
            // node-b's filesystem has nothing at this path, so the
            // storage node's own RETR fails and reports back success=false.
            $connection->receiveFromClient("RETR /does-not-exist.txt\r\n");
        });

        $this->waitForReply($connection, '426 ', function (): void {
            Loop::get()->stop();
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('426 ', $connection->written);
    }

    public function testTheIdleTimeoutClosesTheConnection(): void
    {
        $connection = new FakeConnection();
        $logger = new InMemoryLogger();

        $connection->on('close', function (): void {
            Loop::get()->stop();
        });

        new ControlConnection(
            $connection,
            $this->commandProcessor(),
            $this->dataCommandHandlers(),
            new PortRange(50000, 50100),
            10,
            1,
            $logger
        );

        $this->runLoopWithTimeout();

        $this->assertTrue($connection->closed);
        $this->assertStringContainsString('421 ', $connection->written);
        $this->assertCount(1, $logger->recordsContaining('idle timeout'));
    }

    /**
     * @param CommandHandlerInterface[] $overrides
     */
    private function commandProcessor(array $overrides = [], bool $ftpsEnabled = false, bool $validateClientIp = true): CommandProcessor
    {
        if ($validateClientIp) {
            $authenticator = new InMemoryAuthenticator(['tester' => 'secret']);
        } else {
            // FakeConnection's remote address is a fixed fake IP,
            // which will never match a real Connector-based
            // test client's real 127.0.0.1 origin. That mismatch is a
            // real feature (see NodeChannelConnectionTest's own dedicated
            // IP-mismatch coverage) but isn't what the tests using this
            // branch are about, so they opt out of it here instead.
            $authResult = $this->createMock(AuthResultInterface::class);
            $authResult->method('isAuthenticated')->willReturn(true);
            $authResult->method('getUser')->willReturn(new InMemoryUser('tester'));
            $authResult->method('shouldValidateClientIp')->willReturn(false);

            $authenticator = $this->createMock(AuthenticatorInterface::class);
            $authenticator->method('authenticate')->willReturn($authResult);
        }

        $handlers = [
            new Handler\UserCommandHandler(),
            new Handler\PassCommandHandler($authenticator, new NodePreferenceCache()),
            new Handler\QuitCommandHandler(),
            new Handler\PwdCommandHandler(),
            new Handler\AuthCommandHandler($ftpsEnabled),
            new Handler\PbszCommandHandler($ftpsEnabled),
            new Handler\ProtCommandHandler($ftpsEnabled),
        ];

        return new CommandProcessor(\array_merge($handlers, $overrides));
    }

    /**
     * @return Handler\ListCommandHandler[]|Handler\RetrCommandHandler[]|Handler\StorCommandHandler[]
     */
    private function dataCommandHandlers(?InMemoryFilesystem $filesystem = null): array
    {
        $filesystem = $filesystem ?? new InMemoryFilesystem();

        return [
            new Handler\ListCommandHandler(new InMemoryDirectoryReader($filesystem)),
            new Handler\RetrCommandHandler(new InMemoryFileReader($filesystem)),
            new Handler\StorCommandHandler(new InMemoryFileWriter($filesystem)),
        ];
    }

    private function clusterConfig(int $nodeChannelPort, string $sharedSecret = 'shared-secret', ?PortRange $passivePortRange = null): Config
    {
        return new Config(
            $nodeChannelPort + 1000,
            $passivePortRange ?? new PortRange(50000, 50100),
            $this->tls(),
            'node-a',
            $nodeChannelPort,
            [
                // Deliberately different loopback addresses, not just
                // different names; Config has a single nodeChannelPort
                // shared by every node, so "connect to node-a" and
                // "connect to node-b" would otherwise both resolve to
                // 127.0.0.1:$nodeChannelPort, indistinguishable, and in
                // the one test that forwards a connection *back* to
                // node-a, that meant node-b was actually looping back and
                // reconnecting to itself. 127.0.0.2 is a normal loopback
                // alias and keeps every node genuinely separately addressable.
                new ClusterNode('node-a', '127.0.0.1'),
                new ClusterNode('node-b', '127.0.0.2'),
            ],
            $sharedSecret,
            300,
            10
        );
    }

    private function passiveRouter(
        int $nodeChannelPort,
        StaticNodeLocation $location,
        ?NodePreferenceCache $nodePreferenceCache = null,
        ?InMemoryLogger $logger = null,
        ?PortRange $passivePortRange = null
    ): PassiveRouter {
        $config = $this->clusterConfig($nodeChannelPort, 'shared-secret', $passivePortRange);

        return new PassiveRouter(
            $config,
            new PassiveChannelManager($config->getPassivePortRange(), $config->getPassiveListenerTimeout(), $config->getTls()),
            new NodeChannelClient($config),
            $nodePreferenceCache ?? new NodePreferenceCache(),
            new StaticFileLocator($location),
            $logger ?? new NullLogger()
        );
    }

    private function startNodeB(int $nodeChannelPort, InMemoryFilesystem $filesystem, string $sharedSecret = 'shared-secret'): NodeChannelServer
    {
        $config = $this->clusterConfig($nodeChannelPort, $sharedSecret);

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

    /**
     * Polls $condition every 20ms until it returns true, then calls
     * $then. Used instead of a fixed-delay timer to wait for an async
     * reply to actually arrive (a real node-channel round-trip: TCP
     * connect, TLS handshake, JSON exchange). A fixed delay is either
     * too slow under a heavily-loaded test run (this file alone opens a
     * lot of real sockets) or wastefully long otherwise.
     */
    private function waitUntil(callable $condition, callable $then): void
    {
        $attempt = function () use ($condition, $then, &$attempt): void {
            if ($condition()) {
                $then();

                return;
            }

            Loop::get()->addTimer(0.02, $attempt);
        };

        $attempt();
    }

    private function waitForReply(FakeConnection $connection, string $needle, callable $then): void
    {
        $this->waitUntil(function () use ($connection, $needle): bool {
            return \strpos($connection->written, $needle) !== false;
        }, $then);
    }

    private function lastReplyLine(string $written): string
    {
        $lines = \explode("\r\n", \rtrim($written, "\r\n"));

        return \end($lines);
    }

    private function parsePasvPort(string $pasvReplyLine): int
    {
        $octets = $this->parsePasvOctets($pasvReplyLine);

        return ((int) $octets[4] * 256) + (int) $octets[5];
    }

    private function parsePasvHost(string $pasvReplyLine): string
    {
        $octets = $this->parsePasvOctets($pasvReplyLine);

        return $octets[0] . '.' . $octets[1] . '.' . $octets[2] . '.' . $octets[3];
    }

    /**
     * @return string[]
     */
    private function parsePasvOctets(string $pasvReplyLine): array
    {
        \preg_match('/\((\d+,\d+,\d+,\d+,\d+,\d+)\)/', $pasvReplyLine, $matches);

        return \explode(',', $matches[1]);
    }

    private function tls(): TlsCertificate
    {
        return new TlsCertificate(
            \dirname(__DIR__) . '/Support/certs/node.crt',
            \dirname(__DIR__) . '/Support/certs/node.key'
        );
    }
}
