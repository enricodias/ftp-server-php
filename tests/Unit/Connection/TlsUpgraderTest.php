<?php

namespace enricodias\FtpServer\Tests\Unit\Connection;

use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Connection\TlsUpgrader;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;
use React\Promise\PromiseInterface;

final class TlsUpgraderTest extends TestCase
{
    public function testItRejectsAConnectionThatIsNotARealSocketConnection(): void
    {
        $upgrader = new TlsUpgrader($this->tls());
        $connection = new FakeConnection();

        $promise = $upgrader->upgrade($connection);

        $this->assertInstanceOf(PromiseInterface::class, $promise);

        $reason = null;
        $promise->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });

        $this->assertInstanceOf(\RuntimeException::class, $reason);
        $this->assertSame('Cannot upgrade a non-TCP connection to TLS.', $reason->getMessage());
    }

    private function tls(): TlsCertificate
    {
        return new TlsCertificate(
            __DIR__ . '/../../Support/certs/node.crt',
            __DIR__ . '/../../Support/certs/node.key'
        );
    }
}
