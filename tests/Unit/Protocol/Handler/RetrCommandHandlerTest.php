<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\RetrCommandHandler;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;
use React\Promise\Deferred;
use React\Stream\ThroughStream;

final class RetrCommandHandlerTest extends TestCase
{
    public function testItStreamsTheFileToTheDataConnection(): void
    {
        $readStream = new ThroughStream();

        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileReader->expects($this->once())
            ->method('openReadStream')
            ->with($this->anything(), '/report.txt', 100)
            ->willReturn($readStream);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new RetrCommandHandler($fileReader);
        $handler->handle(Command::parse('RETR report.txt'), $this->authenticatedSession(), 100, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $readStream->write('hello ');
        $readStream->write('world');
        $readStream->end();

        $this->assertSame('hello world', $connection->written);
        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(226, $replies[1]->getCode());
    }

    public function testItRejectsAMissingFileName(): void
    {
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileReader->expects($this->never())->method('openReadStream');

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new RetrCommandHandler($fileReader);
        $handler->handle(Command::parse('RETR'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(501, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileReader->method('openReadStream')->willThrowException(new StorageOperationException('Not found.'));

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new RetrCommandHandler($fileReader);
        $handler->handle(Command::parse('RETR report.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(550, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItSends426WhenTheSourceStreamErrors(): void
    {
        $readStream = new ThroughStream();

        $fileReader = $this->createMock(FileReaderInterface::class);
        $fileReader->method('openReadStream')->willReturn($readStream);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new RetrCommandHandler($fileReader);
        $handler->handle(Command::parse('RETR report.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $readStream->emit('error', [new \RuntimeException('read failed')]);

        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(426, $replies[1]->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
