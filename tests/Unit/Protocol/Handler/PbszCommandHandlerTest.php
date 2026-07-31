<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\PbszCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class PbszCommandHandlerTest extends TestCase
{
    public function testItRejectsPbszWhenFtpsIsNotEnabled(): void
    {
        $handler = new PbszCommandHandler(false);

        $reply = $handler->handle(Command::parse('PBSZ 0'), new Session());

        $this->assertSame(502, $reply->getCode());
    }

    public function testItRejectsAnyValueOtherThanZero(): void
    {
        $handler = new PbszCommandHandler(true);

        $reply = $handler->handle(Command::parse('PBSZ 1024'), new Session());

        $this->assertSame(501, $reply->getCode());
    }

    public function testItAcceptsPbszZero(): void
    {
        $handler = new PbszCommandHandler(true);

        $reply = $handler->handle(Command::parse('PBSZ 0'), new Session());

        $this->assertSame(200, $reply->getCode());
    }
}
