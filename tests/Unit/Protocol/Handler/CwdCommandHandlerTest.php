<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\CwdCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class CwdCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new CwdCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('CWD /reports'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItDelegatesToTheDirectoryChanger(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(true);
        $directoryReader->method('isDirectory')->willReturn(true);

        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        $handler = new CwdCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('CWD reports'), $session);

        $this->assertSame(250, $reply->getCode());
        $this->assertSame('/reports', $session->getWorkingDirectory());
    }
}
