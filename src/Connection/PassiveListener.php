<?php

namespace enricodias\FtpServer\Connection;

use React\EventLoop\Loop;
use React\EventLoop\TimerInterface;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\ConnectionInterface;
use React\Socket\ServerInterface;

/**
 * Wraps a single passive-mode listener (a plain TcpServer, or a
 * SecureServer when PROT P is active): accepts at most one connection,
 * then closes itself, whether that connection arrives, the listener is
 * cancelled by a new PASV command, or a timeout elapses first.
 */
final class PassiveListener
{
    /**
     * @var ServerInterface
     */
    private $tcpServer;

    /**
     * @var Deferred
     */
    private $deferred;

    /**
     * @var TimerInterface|null
     */
    private $timeoutTimer;

    /**
     * @var bool
     */
    private $settled = false;

    public function __construct(ServerInterface $tcpServer, int $timeoutSeconds)
    {
        $this->tcpServer = $tcpServer;
        $this->deferred = new Deferred();

        $tcpServer->on('connection', function (ConnectionInterface $connection): void {
            $this->settle($connection);
        });

        $tcpServer->on('error', function (\Throwable $exception): void {
            $this->fail($exception);
        });

        $this->timeoutTimer = Loop::get()->addTimer($timeoutSeconds, function (): void {
            $this->fail(new \RuntimeException('Timed out waiting for the data connection.'));
        });
    }

    public function promise(): PromiseInterface
    {
        return $this->deferred->promise();
    }

    public function getPort(): int
    {
        $address = $this->tcpServer->getAddress();

        return (int) \substr((string) $address, \strrpos((string) $address, ':') + 1);
    }

    public function cancel(): void
    {
        $this->fail(new \RuntimeException('Superseded by a new PASV command.'));
    }

    private function settle(ConnectionInterface $connection): void
    {
        if ($this->settled) {
            $connection->close();

            return;
        }

        $this->settled = true;
        $this->cancelTimer();
        $this->tcpServer->close();
        TlsGracefulShutdown::arm($connection);
        $this->deferred->resolve($connection);
    }

    private function fail(\Throwable $exception): void
    {
        if ($this->settled) {
            return;
        }

        $this->settled = true;
        $this->cancelTimer();
        $this->tcpServer->close();
        $this->deferred->reject($exception);
    }

    private function cancelTimer(): void
    {
        if ($this->timeoutTimer !== null) {
            Loop::get()->cancelTimer($this->timeoutTimer);
            $this->timeoutTimer = null;
        }
    }
}
