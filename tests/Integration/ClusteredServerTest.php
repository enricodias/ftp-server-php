<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Server;
use enricodias\FtpServer\Tests\Support\InMemoryAuthenticator;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use enricodias\FtpServer\Tests\Support\InMemoryLogger;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use enricodias\FtpServer\Tests\Support\StaticFileLocator;
use enricodias\FtpServer\Tests\Support\StaticNodeLocation;
use PHPUnit\Framework\TestCase;
use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;

/**
 * Full-stack clustered tests: two real Server instances, a real client
 * driving PASV/RETR over the wire against the control node. Unlike
 * NodeChannelTest (which exercises NodeChannelConnection/Client/Server
 * directly), this goes through the real ControlConnection/PassiveRouter
 * on both ends, so it's the only place the PASV guess-vs-reality
 * mechanism gets exercised end-to-end rather than at the
 * node-channel-protocol level.
 */
final class ClusteredServerTest extends TestCase
{
    use RunsEventLoop;

    private const CONTROL_PORT = 21500;
    private const CONTROL_NODE_CHANNEL_PORT = 21550;
    private const STORAGE_PORT = 21501;
    private const STORAGE_NODE_CHANNEL_PORT = 21551;

    /**
     * @var Server|null
     */
    private $controlServer;

    /**
     * @var Server|null
     */
    private $storageServer;

    protected function tearDown(): void
    {
        if ($this->controlServer !== null) {
            $this->controlServer->stop();
            $this->controlServer = null;
        }

        if ($this->storageServer !== null) {
            $this->storageServer->stop();
            $this->storageServer = null;
        }
    }

    public function testAWrongLocalGuessIsRelayedAndTheGuessImprovesForTheNextRequest(): void
    {
        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/report.txt', 'content that actually lives on node-b');

        $authenticator = new InMemoryAuthenticator(['tester' => 'secret']);
        $directoryReader = new InMemoryDirectoryReader($filesystem);
        $fileReader = new InMemoryFileReader($filesystem);
        $fileWriter = new InMemoryFileWriter($filesystem);
        $logger = new InMemoryLogger();

        $nodes = [
            new ClusterNode('node-a', '127.0.0.1'),
            new ClusterNode('node-b', '127.0.0.1'),
        ];

        // The control node's own FileLocator always says the file belongs
        // to node-b. Nothing has been cached yet for this (brand new)
        // user, so PassiveRouter's very first PASV guess defaults to
        // local, guaranteed wrong, forcing the relay() path.
        $this->controlServer = new Server(
            $this->buildConfig(self::CONTROL_PORT, 'node-a', self::CONTROL_NODE_CHANNEL_PORT, $nodes),
            $authenticator,
            $directoryReader,
            $fileReader,
            $fileWriter,
            new StaticFileLocator(StaticNodeLocation::remote('node-b')),
            $logger
        );
        $this->controlServer->listen();

        // node-b is the real owner in this scenario, so its own locator
        // always reports local, it never needs to redirect further.
        $this->storageServer = new Server(
            $this->buildConfig(self::STORAGE_PORT, 'node-b', self::STORAGE_NODE_CHANNEL_PORT, $nodes),
            $authenticator,
            $directoryReader,
            $fileReader,
            $fileWriter,
            new StaticFileLocator(StaticNodeLocation::local()),
            $logger
        );
        $this->storageServer->listen();

        $firstDownload = $this->retrieveFile(self::CONTROL_PORT, '/report.txt');
        $this->assertSame('content that actually lives on node-b', $firstDownload);

        $relayLogsAfterFirstRequest = $logger->recordsContaining('relaying through this node');
        $this->assertCount(1, $relayLogsAfterFirstRequest, 'The first request should have been relayed through the control node.');

        // Same user, a fresh connection: NodePreferenceCache should have
        // learned "node-b" from the FileLocator::locate() call the first
        // request made, so this PASV guesses remote-and-correct, a
        // direct, zero-hop client<->node-b data connection instead of a
        // relay through the control node.
        $secondDownload = $this->retrieveFile(self::CONTROL_PORT, '/report.txt');
        $this->assertSame('content that actually lives on node-b', $secondDownload);

        $relayLogsAfterSecondRequest = $logger->recordsContaining('relaying through this node');
        $this->assertCount(1, $relayLogsAfterSecondRequest, 'The second request should not have needed a relay, the guess should have been correct this time.');
    }

    private function retrieveFile(int $port, string $path): string
    {
        $received = '';
        $buffer = '';
        $downloaded = '';
        $connector = new Connector();

        $connector->connect('127.0.0.1:' . $port)->then(function (ConnectionInterface $connection) use (&$received, &$buffer, &$downloaded, $path): void {
            $connection->on('data', function (string $chunk) use (&$received, &$buffer, &$downloaded, $connection, $path): void {
                $received .= $chunk;
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("USER tester\r\n");
                    }

                    if (\strpos($line, '331 ') === 0) {
                        $connection->write("PASS secret\r\n");
                    }

                    if (\strpos($line, '230 ') === 0) {
                        $connection->write("PASV\r\n");
                    }

                    if (\strpos($line, '227 ') === 0) {
                        $dataPort = $this->parsePasvPort($line);

                        (new Connector())->connect('127.0.0.1:' . $dataPort)->then(function (ConnectionInterface $dataConnection) use (&$downloaded, $connection, $path): void {
                            $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                                $downloaded .= $chunk;
                            });

                            $connection->write('RETR ' . $path . "\r\n");
                        });
                    }

                    if (\strpos($line, '226 ') === 0) {
                        $connection->write("QUIT\r\n");
                    }
                }
            });

            $connection->on('close', function (): void {
                Loop::get()->stop();
            });
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('226 ', $received, 'The transfer did not complete within the timeout.');

        return $downloaded;
    }

    /**
     * @param ClusterNode[] $nodes
     */
    private function buildConfig(int $mainPort, string $nodeId, int $nodeChannelPort, array $nodes): Config
    {
        return new Config(
            $mainPort,
            new PortRange(50000, 50100),
            $this->tls(),
            $nodeId,
            $nodeChannelPort,
            $nodes,
            'shared-secret',
            300,
            // Deliberately smaller than RunsEventLoop's backstop, see
            // that trait's docblock for why a leaked timer here would be
            // a problem for later tests.
            10
        );
    }

    private function parsePasvPort(string $pasvReplyLine): int
    {
        \preg_match('/\((\d+,\d+,\d+,\d+,\d+,\d+)\)/', $pasvReplyLine, $matches);
        $octets = \explode(',', $matches[1]);

        return ((int) $octets[4] * 256) + (int) $octets[5];
    }

    private function tls(): TlsCertificate
    {
        return new TlsCertificate(
            \dirname(__DIR__) . '/Support/certs/node.crt',
            \dirname(__DIR__) . '/Support/certs/node.key'
        );
    }
}
