<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\UserCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class UserCommandHandlerTest extends TestCase
{
    public function testItStartsALoginAttempt(): void
    {
        $handler = new UserCommandHandler();
        $session = new Session();

        $reply = $handler->handle(Command::parse('USER test'), $session);

        $this->assertSame(331, $reply->getCode());
        $this->assertSame('test', $session->getPendingUsername());
    }

    public function testItRejectsAMissingUsername(): void
    {
        $handler = new UserCommandHandler();

        $reply = $handler->handle(Command::parse('USER'), new Session());

        $this->assertSame(501, $reply->getCode());
    }
}
