<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\AuthCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class AuthCommandHandlerTest extends TestCase
{
    public function testItRejectsAuthWhenFtpsIsNotEnabled(): void
    {
        $handler = new AuthCommandHandler(false);

        $reply = $handler->handle(Command::parse('AUTH TLS'), new Session());

        $this->assertSame(502, $reply->getCode());
        $this->assertFalse($reply->shouldStartTls());
    }

    public function testItRejectsAnyMechanismOtherThanTls(): void
    {
        $handler = new AuthCommandHandler(true);

        $reply = $handler->handle(Command::parse('AUTH SSL'), new Session());

        $this->assertSame(504, $reply->getCode());
        $this->assertFalse($reply->shouldStartTls());
    }

    public function testItAcceptsAuthTlsAndRequestsTheUpgrade(): void
    {
        $handler = new AuthCommandHandler(true);

        $reply = $handler->handle(Command::parse('AUTH TLS'), new Session());

        $this->assertSame(234, $reply->getCode());
        $this->assertTrue($reply->shouldStartTls());
    }

    public function testItIsIdempotentWhenAlreadySecure(): void
    {
        $handler = new AuthCommandHandler(true);
        $session = new Session();
        $session->markSecure();

        $reply = $handler->handle(Command::parse('AUTH TLS'), $session);

        $this->assertSame(234, $reply->getCode());
        $this->assertFalse($reply->shouldStartTls());
    }
}
