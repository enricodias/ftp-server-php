<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\DeleCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class DeleCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $handler = new DeleCommandHandler($fileWriter);

        $reply = $handler->handle(Command::parse('DELE report.txt'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItDeletesTheFile(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->expects($this->once())->method('delete');

        $handler = new DeleCommandHandler($fileWriter);
        $reply = $handler->handle(Command::parse('DELE report.txt'), $this->authenticatedSession());

        $this->assertSame(250, $reply->getCode());
    }

    public function testItTranslatesAStorageFailureIntoA550Reply(): void
    {
        $fileWriter = $this->createMock(FileWriterInterface::class);
        $fileWriter->method('delete')->willThrowException(new StorageOperationException('Not found.'));

        $handler = new DeleCommandHandler($fileWriter);
        $reply = $handler->handle(Command::parse('DELE report.txt'), $this->authenticatedSession());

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
