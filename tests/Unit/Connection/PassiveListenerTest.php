<?php

namespace enricodias\FtpServer\Tests\Unit\Connection;

use enricodias\FtpServer\Connection\PassiveListener;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use enricodias\FtpServer\Tests\Support\FakeServer;
use PHPUnit\Framework\TestCase;

final class PassiveListenerTest extends TestCase
{
    public function testItResolvesWithTheConnectionAndClosesTheServer(): void
    {
        $server = new FakeServer();
        $listener = new PassiveListener($server, 10);

        $connection = new FakeConnection();
        $resolved = null;

        $listener->promise()->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        });

        $server->emit('connection', [$connection]);

        $this->assertSame($connection, $resolved);
        $this->assertTrue($server->closed);
    }

    public function testASecondConnectionAfterTheFirstIsClosedAndIgnored(): void
    {
        $server = new FakeServer();
        $listener = new PassiveListener($server, 10);

        $first = new FakeConnection();
        $second = new FakeConnection();
        $resolved = null;

        $listener->promise()->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        });

        $server->emit('connection', [$first]);
        $server->emit('connection', [$second]);

        $this->assertSame($first, $resolved);
        $this->assertTrue($second->closed);
        $this->assertFalse($first->closed);
    }

    public function testAServerErrorRejectsThePromiseAndClosesTheServer(): void
    {
        $server = new FakeServer();
        $listener = new PassiveListener($server, 10);

        $reason = null;

        $listener->promise()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });

        $server->emit('error', [new \RuntimeException('Accept failed.')]);

        $this->assertInstanceOf(\RuntimeException::class, $reason);
        $this->assertSame('Accept failed.', $reason->getMessage());
        $this->assertTrue($server->closed);
    }

    public function testCancelRejectsThePromiseAndClosesTheServer(): void
    {
        $server = new FakeServer();
        $listener = new PassiveListener($server, 10);

        $reason = null;

        $listener->promise()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });

        $listener->cancel();

        $this->assertInstanceOf(\RuntimeException::class, $reason);
        $this->assertSame('Superseded by a new PASV command.', $reason->getMessage());
        $this->assertTrue($server->closed);
    }

    public function testACancelAfterAConnectionAlreadyArrivedIsANoOp(): void
    {
        $server = new FakeServer();
        $listener = new PassiveListener($server, 10);

        $connection = new FakeConnection();
        $resolved = null;
        $rejected = false;

        $listener->promise()->then(function ($value) use (&$resolved): void {
            $resolved = $value;
        }, function () use (&$rejected): void {
            $rejected = true;
        });

        $server->emit('connection', [$connection]);
        $listener->cancel();

        $this->assertSame($connection, $resolved);
        $this->assertFalse($rejected);
    }

    public function testGetPortParsesTheServersAddress(): void
    {
        $server = new FakeServer('tcp://0.0.0.0:54321');
        $listener = new PassiveListener($server, 10);

        $this->assertSame(54321, $listener->getPort());

        // Nothing else settles this listener; cancel explicitly so its internal
        // timeout timer doesn't outlive this test on the shared event loop.
        // Silence the resulting rejection since nothing here needs it.
        $listener->promise()->then(null, function (): void {
        });
        $listener->cancel();
    }
}
