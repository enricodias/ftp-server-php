<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\SystCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class SystCommandHandlerTest extends TestCase
{
    public function testItDoesNotRequireAuthentication(): void
    {
        $handler = new SystCommandHandler();

        $reply = $handler->handle(Command::parse('SYST'), new Session());

        $this->assertSame(215, $reply->getCode());
    }
}
