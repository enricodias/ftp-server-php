<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\CdupCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class CdupCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new CdupCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('CDUP'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItMovesUpOneDirectory(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(true);
        $directoryReader->method('isDirectory')->willReturn(true);

        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);
        $session->setWorkingDirectory('/home/test');

        $handler = new CdupCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('CDUP'), $session);

        $this->assertSame(250, $reply->getCode());
        $this->assertSame('/home', $session->getWorkingDirectory());
    }
}
