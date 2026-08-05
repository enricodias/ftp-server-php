<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\InvalidConfigException;
use enricodias\FtpServer\Server;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use PHPUnit\Framework\TestCase;
use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;
use React\Socket\TcpServer;

final class ServerTest extends TestCase
{
    use RunsEventLoop;

    /**
     * @var Server|null
     */
    private $server;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            $this->server->stop();
            $this->server = null;
        }
    }

    public function testAClientCanConnectLoginAndQuit(): void
    {
        $user = $this->createMock(UserInterface::class);

        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(true);

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21100, new PortRange(50000, 50100));

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);
        $this->server->listen();

        $received = '';
        $buffer = '';
        $connector = new Connector();

        $connector->connect('127.0.0.1:21100')->then(function (ConnectionInterface $connection) use (&$received, &$buffer): void {
            $connection->on('data', function (string $chunk) use (&$received, &$buffer, $connection): void {
                $received .= $chunk;
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("USER test\r\n");
                    }

                    if (\strpos($line, '331 ') === 0) {
                        $connection->write("PASS secret\r\n");
                    }

                    if (\strpos($line, '230 ') === 0) {
                        $connection->write("QUIT\r\n");
                    }
                }
            });

            $connection->on('close', function (): void {
                Loop::get()->stop();
            });
        });

        $this->runLoopWithTimeout();

        $this->assertStringStartsWith('220 ', $received);
        $this->assertStringContainsString('331 ', $received);
        $this->assertStringContainsString('230 ', $received);
        $this->assertStringContainsString('221 ', $received);
    }

    public function testListenIsIdempotentSoRunDoesNotDoubleBind(): void
    {
        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21101, new PortRange(50000, 50100));

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);

        $this->server->listen();
        $this->server->listen();

        $this->addToAssertionCount(1);
    }

    public function testItRejectsAClusteredConfigWithoutAFileLocator(): void
    {
        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(
            21102,
            new PortRange(50000, 50100),
            new TlsCertificate(
                \dirname(__DIR__) . '/Support/certs/node.crt',
                \dirname(__DIR__) . '/Support/certs/node.key'
            ),
            'node-a',
            21902,
            [
                new ClusterNode('node-a', '127.0.0.1'),
                new ClusterNode('node-b', '127.0.0.1'),
            ],
            'shared-secret'
        );

        $this->expectException(InvalidConfigException::class);

        new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);
    }

    public function testListenRethrowsAndLogsWhenTheMainPortCannotBeBound(): void
    {
        $blocker = new TcpServer('0.0.0.0:21103');

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21103, new PortRange(50000, 50100));

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);

        try {
            $this->expectException(\Throwable::class);

            $this->server->listen();
        } finally {
            $blocker->close();
        }
    }

    public function testRunListensAndDrivesTheEventLoop(): void
    {
        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21104, new PortRange(50000, 50100));

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);

        $connected = false;

        // Armed on the shared loop before run() ever starts it: run() is
        // expected to call listen() first (so the port is already bound
        // by the time this fires) and then drive the loop itself.
        Loop::get()->addTimer(0.2, function () use (&$connected): void {
            (new Connector())->connect('127.0.0.1:21104')->then(function () use (&$connected): void {
                $connected = true;
                Loop::get()->stop();
            });
        });

        Loop::get()->addTimer(30, function (): void {
            Loop::get()->stop();
        });

        $this->server->run();

        $this->assertTrue($connected);
    }
}
