<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\ProtCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class ProtCommandHandlerTest extends TestCase
{
    public function testItRejectsProtWhenFtpsIsNotEnabled(): void
    {
        $handler = new ProtCommandHandler(false);

        $reply = $handler->handle(Command::parse('PROT P'), new Session());

        $this->assertSame(502, $reply->getCode());
    }

    public function testItRejectsUnsupportedProtectionLevels(): void
    {
        $handler = new ProtCommandHandler(true);

        $reply = $handler->handle(Command::parse('PROT E'), new Session());

        $this->assertSame(504, $reply->getCode());
    }

    public function testItRejectsProtPBeforeAuthTls(): void
    {
        $handler = new ProtCommandHandler(true);
        $session = new Session();

        $reply = $handler->handle(Command::parse('PROT P'), $session);

        $this->assertSame(503, $reply->getCode());
        $this->assertSame(Session::PROTECTION_CLEAR, $session->getDataProtectionLevel());
    }

    public function testItAcceptsProtPAfterAuthTls(): void
    {
        $handler = new ProtCommandHandler(true);
        $session = new Session();
        $session->markSecure();

        $reply = $handler->handle(Command::parse('PROT P'), $session);

        $this->assertSame(200, $reply->getCode());
        $this->assertSame(Session::PROTECTION_PRIVATE, $session->getDataProtectionLevel());
    }

    public function testItAcceptsProtCWithoutTls(): void
    {
        $handler = new ProtCommandHandler(true);
        $session = new Session();

        $reply = $handler->handle(Command::parse('PROT C'), $session);

        $this->assertSame(200, $reply->getCode());
        $this->assertSame(Session::PROTECTION_CLEAR, $session->getDataProtectionLevel());
    }
}
