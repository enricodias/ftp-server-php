<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\StorCommandHandler;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;
use React\Promise\Deferred;
use React\Stream\ThroughStream;

final class StorCommandHandlerTest extends TestCase
{
    public function testItStreamsTheUploadIntoTheWriteStream(): void
    {
        $writeStream = new ThroughStream();
        $captured = '';
        $writeStream->on('data', function (string $chunk) use (&$captured): void {
            $captured .= $chunk;
        });

        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->expects($this->once())
            ->method('openWriteStream')
            ->with($this->anything(), '/upload.txt', false)
            ->willReturn($writeStream);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('STOR upload.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $connection->receiveFromClient('hello ');
        $connection->receiveFromClient('world');
        $connection->endFromClient();

        $this->assertSame('hello world', $captured);
        $this->assertSame(150, $replies[0]->getCode());
        $this->assertSame(226, $replies[1]->getCode());
    }

    public function testAppeOpensTheWriteStreamInAppendMode(): void
    {
        $writeStream = new ThroughStream();

        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->expects($this->once())
            ->method('openWriteStream')
            ->with($this->anything(), '/upload.txt', true)
            ->willReturn($writeStream);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('APPE upload.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);
        $connection->endFromClient();

        $this->assertSame(226, $replies[1]->getCode());
    }

    public function testItRejectsAMissingFileName(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->expects($this->never())->method('openWriteStream');

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('STOR'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(501, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItRejectsRestartOffsetForStor(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->expects($this->never())->method('openWriteStream');

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('STOR upload.txt'), $this->authenticatedSession(), 100, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(502, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->method('openWriteStream')->willThrowException(new StorageOperationException('Permission denied.'));

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('STOR upload.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $this->assertSame(550, $replies[1]->getCode());
        $this->assertTrue($connection->closed);
    }

    public function testItSends426WhenTheConnectionErrors(): void
    {
        $writeStream = new ThroughStream();

        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->method('openWriteStream')->willReturn($writeStream);

        $connection = new FakeConnection();
        $deferred = new Deferred();
        $replies = [];

        $handler = new StorCommandHandler($fileWriter);
        $handler->handle(Command::parse('STOR upload.txt'), $this->authenticatedSession(), 0, $deferred->promise(), function (Reply $reply) use (&$replies): void {
            $replies[] = $reply;
        });

        $deferred->resolve($connection);

        $connection->emit('error', [new \RuntimeException('connection reset')]);
        $connection->endFromClient();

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
