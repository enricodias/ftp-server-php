<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\PwdCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class PwdCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $handler = new PwdCommandHandler();

        $reply = $handler->handle(Command::parse('PWD'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItReportsTheCurrentDirectory(): void
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);
        $session->setWorkingDirectory('/home/test');

        $handler = new PwdCommandHandler();
        $reply = $handler->handle(Command::parse('PWD'), $session);

        $this->assertSame(257, $reply->getCode());
        $this->assertSame('257 "/home/test" is the current directory.', $reply->getLines()[0]);
    }

    public function testItEscapesEmbeddedQuotes(): void
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);
        $session->setWorkingDirectory('/home/test"docs');

        $handler = new PwdCommandHandler();
        $reply = $handler->handle(Command::parse('PWD'), $session);

        $this->assertSame('257 "/home/test""docs" is the current directory.', $reply->getLines()[0]);
    }
}
