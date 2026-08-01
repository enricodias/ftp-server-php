<?php

namespace enricodias\FtpServer\Tests\Integration;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Server;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use enricodias\FtpServer\Tests\Support\RunsEventLoop;
use PHPUnit\Framework\TestCase;
use React\EventLoop\Loop;
use React\Socket\Connection;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;

final class ExplicitFtpsTest extends TestCase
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

    public function testAClientCanUpgradeToTlsWithAuthTlsAndThenLogin(): void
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

        $config = new Config(21200, new PortRange(50000, 50100), $this->tls());

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);
        $this->server->listen();

        $received = '';
        $buffer = '';
        $secured = false;
        $connector = new Connector();

        $connector->connect('127.0.0.1:21200')->then(function (ConnectionInterface $connection) use (&$received, &$buffer, &$secured): void {
            $connection->on('data', function (string $chunk) use (&$received, &$buffer, &$secured, $connection): void {
                $received .= $chunk;
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("AUTH TLS\r\n");
                    }

                    if (\strpos($line, '234 ') === 0 && !$secured) {
                        $secured = true;

                        $this->enableClientCrypto($connection, function () use ($connection): void {
                            $connection->write("USER test\r\n");
                        });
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

        $this->assertStringContainsString('234 ', $received);
        $this->assertStringContainsString('331 ', $received);
        $this->assertStringContainsString('230 ', $received);
        $this->assertStringContainsString('221 ', $received);
    }

    public function testProtPEncryptsThePassiveDataConnection(): void
    {
        $user = $this->createMock(UserInterface::class);

        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(false);

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $filesystem = new InMemoryFilesystem();
        $filesystem->createFile('/secure.txt', 'downloaded over an encrypted data connection');

        // Passive listener timeout deliberately smaller than
        // RunsEventLoop's backstop, see that trait's docblock for why a
        // leaked timer here would be a problem for later tests.
        $config = new Config(21202, new PortRange(50000, 50100), $this->tls(), null, null, [], null, 300, 10);

        $this->server = new Server(
            $config,
            $authenticator,
            new InMemoryDirectoryReader($filesystem),
            new InMemoryFileReader($filesystem),
            new InMemoryFileWriter($filesystem)
        );
        $this->server->listen();

        $received = '';
        $buffer = '';
        $secured = false;
        $downloaded = '';
        $connector = new Connector();

        $insecureTlsConnector = new Connector([
            'tls' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ]);

        $connector->connect('127.0.0.1:21202')->then(function (ConnectionInterface $connection) use (&$received, &$buffer, &$secured, &$downloaded, $insecureTlsConnector): void {
            $connection->on('data', function (string $chunk) use (&$received, &$buffer, &$secured, &$downloaded, $connection, $insecureTlsConnector): void {
                $received .= $chunk;
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("AUTH TLS\r\n");
                    }

                    if (\strpos($line, '234 ') === 0 && !$secured) {
                        $secured = true;

                        $this->enableClientCrypto($connection, function () use ($connection): void {
                            $connection->write("USER test\r\n");
                        });
                    }

                    if (\strpos($line, '331 ') === 0) {
                        $connection->write("PASS secret\r\n");
                    }

                    if (\strpos($line, '230 ') === 0) {
                        $connection->write("PBSZ 0\r\n");
                    }

                    if (\strpos($line, '200 PBSZ') === 0) {
                        $connection->write("PROT P\r\n");
                    }

                    if (\strpos($line, '200 Protection') === 0) {
                        $connection->write("PASV\r\n");
                    }

                    if (\strpos($line, '227 ') === 0) {
                        $port = $this->parsePasvPort($line);

                        $insecureTlsConnector->connect('tls://127.0.0.1:' . $port)->then(function (ConnectionInterface $dataConnection) use (&$downloaded, $connection): void {
                            $dataConnection->on('data', function (string $chunk) use (&$downloaded): void {
                                $downloaded .= $chunk;
                            });

                            $connection->write("RETR /secure.txt\r\n");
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

        $this->assertSame('downloaded over an encrypted data connection', $downloaded);
        $this->assertStringContainsString('226 ', $received);
    }

    public function testAuthIsRejectedWhenFtpsIsNotConfigured(): void
    {
        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileWriter = $this->createMock(FileWriterInterface::class);

        $config = new Config(21201, new PortRange(50000, 50100));

        $this->server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter);
        $this->server->listen();

        $received = '';
        $buffer = '';
        $connector = new Connector();

        $connector->connect('127.0.0.1:21201')->then(function (ConnectionInterface $connection) use (&$received, &$buffer): void {
            $connection->on('data', function (string $chunk) use (&$received, &$buffer, $connection): void {
                $received .= $chunk;
                $buffer .= $chunk;

                while (($newlinePosition = \strpos($buffer, "\r\n")) !== false) {
                    $line = \substr($buffer, 0, $newlinePosition);
                    $buffer = \substr($buffer, $newlinePosition + 2);

                    if (\strpos($line, '220 ') === 0) {
                        $connection->write("AUTH TLS\r\n");
                    }

                    if (\strpos($line, '502 ') === 0) {
                        $connection->write("QUIT\r\n");
                    }
                }
            });

            $connection->on('close', function (): void {
                Loop::get()->stop();
            });
        });

        $this->runLoopWithTimeout();

        $this->assertStringContainsString('502 ', $received);
        $this->assertStringContainsString('221 ', $received);
    }

    /**
     * react/socket's Connector has no public API for a mid-stream
     * client-side TLS upgrade either, so this drives
     * stream_socket_enable_crypto() on the underlying stream directly,
     * polling it the same way React\Socket\StreamEncryption does on the
     * server side.
     */
    private function enableClientCrypto(ConnectionInterface $connection, callable $onSecure): void
    {
        if (!$connection instanceof Connection) {
            return;
        }

        $connection->pause();

        \stream_context_set_option($connection->stream, 'ssl', 'verify_peer', false);
        \stream_context_set_option($connection->stream, 'ssl', 'verify_peer_name', false);
        \stream_context_set_option($connection->stream, 'ssl', 'allow_self_signed', true);

        $attempt = function () use ($connection, $onSecure, &$attempt): void {
            $result = @\stream_socket_enable_crypto($connection->stream, true, \STREAM_CRYPTO_METHOD_TLS_CLIENT);

            if ($result === true) {
                $connection->resume();
                $onSecure();

                return;
            }

            if ($result === false) {
                return;
            }

            Loop::get()->addTimer(0.01, $attempt);
        };

        $attempt();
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
