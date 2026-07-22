<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\RmdCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class RmdCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new RmdCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('RMD reports'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItRemovesTheDirectory(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->expects($this->once())->method('deleteDirectory');

        $handler = new RmdCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RMD reports'), $this->authenticatedSession());

        $this->assertSame(250, $reply->getCode());
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('deleteDirectory')->willThrowException(new StorageOperationException('Not empty.'));

        $handler = new RmdCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RMD reports'), $this->authenticatedSession());

        $this->assertSame(550, $reply->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
