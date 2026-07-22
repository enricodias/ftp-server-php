<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\RntoCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class RntoCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new RntoCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('RNTO new.txt'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItRequiresARnfrFirst(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new RntoCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('RNTO new.txt'), $this->authenticatedSession());

        $this->assertSame(503, $reply->getCode());
    }

    public function testItRenamesTheFile(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->expects($this->once())
            ->method('rename')
            ->with($this->anything(), '/old.txt', '/new.txt');

        $session = $this->authenticatedSession();
        $session->setRenameFrom('/old.txt');

        $handler = new RntoCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RNTO new.txt'), $session);

        $this->assertSame(250, $reply->getCode());
        $this->assertNull($session->getRenameFrom());
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('rename')->willThrowException(new StorageOperationException('Destination exists.'));

        $session = $this->authenticatedSession();
        $session->setRenameFrom('/old.txt');

        $handler = new RntoCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RNTO new.txt'), $session);

        $this->assertSame(550, $reply->getCode());
        $this->assertNull($session->getRenameFrom());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
