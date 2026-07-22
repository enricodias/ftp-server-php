<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\NoopCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class NoopCommandHandlerTest extends TestCase
{
    public function testItReplies(): void
    {
        $handler = new NoopCommandHandler();

        $reply = $handler->handle(Command::parse('NOOP'), new Session());

        $this->assertSame(200, $reply->getCode());
    }
}
