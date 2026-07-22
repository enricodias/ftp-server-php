<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\RnfrCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class RnfrCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $handler = new RnfrCommandHandler($directoryReader);

        $reply = $handler->handle(Command::parse('RNFR report.txt'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItStoresTheSourcePathWhenItExists(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(true);

        $session = $this->authenticatedSession();
        $handler = new RnfrCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RNFR report.txt'), $session);

        $this->assertSame(350, $reply->getCode());
        $this->assertSame('/report.txt', $session->getRenameFrom());
    }

    public function testItFailsWhenTheSourceDoesNotExist(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(false);

        $handler = new RnfrCommandHandler($directoryReader);
        $reply = $handler->handle(Command::parse('RNFR report.txt'), $this->authenticatedSession());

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
