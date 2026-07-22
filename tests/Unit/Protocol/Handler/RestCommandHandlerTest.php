<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\RestCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class RestCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $handler = new RestCommandHandler();

        $reply = $handler->handle(Command::parse('REST 100'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    public function testItStoresTheRestartOffset(): void
    {
        $session = $this->authenticatedSession();
        $handler = new RestCommandHandler();

        $reply = $handler->handle(Command::parse('REST 12345'), $session);

        $this->assertSame(350, $reply->getCode());
        $this->assertSame(12345, $session->getRestartOffset());
    }

    public function testItRejectsANonNumericOffset(): void
    {
        $handler = new RestCommandHandler();

        $reply = $handler->handle(Command::parse('REST abc'), $this->authenticatedSession());

        $this->assertSame(501, $reply->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
