<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\QuitCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class QuitCommandHandlerTest extends TestCase
{
    public function testItRepliesAndClosesTheConnection(): void
    {
        $handler = new QuitCommandHandler();

        $reply = $handler->handle(Command::parse('QUIT'), new Session());

        $this->assertSame(221, $reply->getCode());
        $this->assertTrue($reply->shouldCloseConnection());
    }
}
