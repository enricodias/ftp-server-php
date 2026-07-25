<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\ListCommandHandler;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;
use React\Promise\Deferred;

final class ListCommandHandlerTest extends TestCase
{
    public function testItSendsTheListingAndRepliesOnceTheConnectionCloses(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('list')->willReturn([]);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new ListCommandHandler($directoryReader);
        $handler->handle(Command::parse('LIST'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertCount(2, $replies);
        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(226, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItSendsA451WhenTheDirectoryReaderFails(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('list')->willThrowException(new \RuntimeException('boom'));

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new ListCommandHandler($directoryReader);
        $handler->handle(Command::parse('LIST'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(451, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
        $this->assertSame('', $connection->written);
    }

    public function testItSends425WhenTheDataConnectionFails(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $deferred = new Deferred();
        $replies = [];

        $handler = new ListCommandHandler($directoryReader);
        $handler->handle(Command::parse('LIST'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->reject(new \RuntimeException('timed out'));

        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(425, $replies[1]->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
