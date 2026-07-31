<?php

/**
 * Runs a demo FTP server backed by an in-memory virtual filesystem, so you
 * can connect a real FTP client and try out the commands that are
 * implemented so far: login, navigation, folder/file management, and
 * passive-mode listing/upload/download.
 *
 * Usage: php examples/serve.php [port] [username] [password]
 * Defaults: port 2121, username "demo", password "demo".
 *
 * This same script is also used as the server fixture for the real-client
 * integration test in tests/Integration/FtpClientTest.php.
 */

require __DIR__ . '/../vendor/autoload.php';

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Server;
use enricodias\FtpServer\Tests\Support\InMemoryAuthenticator;
use enricodias\FtpServer\Tests\Support\InMemoryDirectoryReader;
use enricodias\FtpServer\Tests\Support\InMemoryFilesystem;
use enricodias\FtpServer\Tests\Support\InMemoryFileReader;
use enricodias\FtpServer\Tests\Support\InMemoryFileWriter;
use Psr\Log\AbstractLogger;

$port = \array_key_exists(1, $argv) ? (int) $argv[1] : 2121;
$username = \array_key_exists(2, $argv) ? $argv[2] : 'demo';
$password = \array_key_exists(3, $argv) ? $argv[3] : 'demo';

$filesystem = new InMemoryFilesystem();
$authenticator = new InMemoryAuthenticator([$username => $password]);
$directoryReader = new InMemoryDirectoryReader($filesystem);
$fileReader = new InMemoryFileReader($filesystem);
$fileWriter = new InMemoryFileWriter($filesystem);

$logger = new class extends AbstractLogger {
    public function log($level, $message, array $context = []): void
    {
        $suffix = $context === [] ? '' : ' ' . \json_encode($context);

        \fwrite(STDOUT, \sprintf('[%s] %s%s%s', \strtoupper((string) $level), $message, $suffix, PHP_EOL));
    }
};

$tlsCertificate = new TlsCertificate(
    __DIR__ . '/../tests/Support/certs/node.crt',
    __DIR__ . '/../tests/Support/certs/node.key'
);

$config = new Config($port, new PortRange(50000, 50100), $tlsCertificate);
$server = new Server($config, $authenticator, $directoryReader, $fileReader, $fileWriter, null, $logger);

$server->listen();

\fwrite(STDOUT, \sprintf('READY %d%s', $port, PHP_EOL));
\fwrite(STDOUT, \sprintf(
    'Connect with any FTP client to 127.0.0.1:%d using username "%s" and password "%s".%s',
    $port,
    $username,
    $password,
    PHP_EOL
));

$server->run();