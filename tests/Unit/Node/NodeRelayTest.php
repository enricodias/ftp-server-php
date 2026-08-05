<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Node\NodeRelay;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;

final class NodeRelayTest extends TestCase
{
    public function testANormalCloseOnEitherSideReportsSuccess(): void
    {
        $a = new FakeConnection();
        $b = new FakeConnection();

        $success = null;

        NodeRelay::relay($a, $b, function (bool $result) use (&$success): void {
            $success = $result;
        });

        $a->close();

        $this->assertTrue($success);
        $this->assertTrue($b->closed);
    }

    public function testAnErrorOnTheFirstSideReportsFailure(): void
    {
        $a = new FakeConnection();
        $b = new FakeConnection();

        $success = null;

        NodeRelay::relay($a, $b, function (bool $result) use (&$success): void {
            $success = $result;
        });

        $a->emit('error', [new \RuntimeException('Socket error.')]);
        $a->close();

        $this->assertFalse($success);
    }

    public function testAnErrorOnTheSecondSideReportsFailure(): void
    {
        $a = new FakeConnection();
        $b = new FakeConnection();

        $success = null;

        NodeRelay::relay($a, $b, function (bool $result) use (&$success): void {
            $success = $result;
        });

        $b->emit('error', [new \RuntimeException('Socket error.')]);
        $b->close();

        $this->assertFalse($success);
    }

    public function testCompletionIsOnlyReportedOnce(): void
    {
        $a = new FakeConnection();
        $b = new FakeConnection();

        $calls = 0;

        NodeRelay::relay($a, $b, function () use (&$calls): void {
            $calls++;
        });

        $a->close();
        // b->end() (called by relay() in response to a's close) closes b
        // too, in turn calling relay()'s own 'close' handler for b.
        $this->assertSame(1, $calls);
    }
}
