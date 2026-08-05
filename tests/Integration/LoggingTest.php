<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Server;
use enricodias\FtpServer\Tests\Support\InMemoryLogger;
use enricodias\FtpServer\Tests\Support\InMemoryUser;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use PHPUnit\Framework\TestCase;
use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;

final class LoggingTest extends TestCase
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

    public function testCommandsAreLoggedWithTheClientIdentifierAndWithoutThePassword(): void
    {
        $user = new InMemoryUser('logging-test-user');

        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(true);

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21203, new PortRange(50000, 50100));
        $logger = new InMemoryLogger();

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter, null, $logger);
        $this->server->listen();

        $buffer = '';
        $connector = new Connector();

        $connector->connect('127.0.0.1:21203')->then(function (ConnectionInterface $connection) use (&$buffer): void {
            $connection->on('data', function (string $chunk) use (&$buffer, $connection): void {
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("USER logging-test-user\r\n");
                    }

                    if (\strpos($line, '331 ') === 0) {
                        $connection->write("PASS secret\r\n");
                    }

                    if (\strpos($line, '230 ') === 0) {
                        $connection->write("PWD\r\n");
                    }

                    if (\strpos($line, '257 ') === 0) {
                        $connection->write("QUIT\r\n");
                    }
                }
            });

            $connection->on('close', function (): void {
                Loop::get()->stop();
            });
        });

        $this->runLoopWithTimeout();

        $commandLogs = $logger->recordsContaining('Command received.');
        $byVerb = [];

        foreach ($commandLogs as $record) {
            $byVerb[$record['context']['verb']] = $record;
        }

        // A clearer failure than "Undefined array key" if the login
        // sequence above didn't fully complete for some reason.
        $this->assertArrayHasKey('USER', $byVerb, 'USER was never logged, the connection likely never completed.');
        $this->assertArrayHasKey('PASS', $byVerb, 'PASS was never logged.');
        $this->assertArrayHasKey('PWD', $byVerb, 'PWD was never logged, login likely did not complete.');

        $this->assertSame('unauthenticated', $byVerb['USER']['context']['client']);
        $this->assertSame('logging-test-user', $byVerb['USER']['context']['argument']);

        $this->assertSame('unauthenticated', $byVerb['PASS']['context']['client']);
        $this->assertArrayNotHasKey('argument', $byVerb['PASS']['context']);

        // PWD is only reachable once authenticated, so this also proves the
        // "client" context switches from "unauthenticated" to the real
        // identifier once login completes.
        $this->assertSame('logging-test-user', $byVerb['PWD']['context']['client']);

        $connectLog = $logger->recordsContaining('Client connected.')[0];
        $this->assertSame('unauthenticated', $connectLog['context']['client']);

        $disconnectLog = $logger->recordsContaining('Client disconnected.')[0];
        $this->assertSame('logging-test-user', $disconnectLog['context']['client']);
    }
}
