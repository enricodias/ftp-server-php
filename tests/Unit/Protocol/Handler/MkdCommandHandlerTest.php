<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\MkdCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class MkdCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new MkdCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('MKD reports'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItRejectsAMissingDirectoryName(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new MkdCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('MKD'), $this->authenticatedSession());

        $this->assertSame(501, $reply->getCode());
    }

    public function testItCreatesTheDirectory(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->expects($this->once())->method('createDirectory');

        $handler = new MkdCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('MKD reports'), $this->authenticatedSession());

        $this->assertSame(257, $reply->getCode());
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('createDirectory')->willThrowException(new StorageOperationException('Already exists.'));

        $handler = new MkdCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('MKD reports'), $this->authenticatedSession());

        $this->assertSame(550, $reply->getCode());
        $this->assertSame('550 Already exists.', $reply->getLines()[0]);
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
