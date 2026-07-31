<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\FeatCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class FeatCommandHandlerTest extends TestCase
{
    public function testItListsSupportedFeatures(): void
    {
        $handler = new FeatCommandHandler();

        $reply = $handler->handle(Command::parse('FEAT'), new Session());

        $this->assertSame(211, $reply->getCode());
        $this->assertSame(
            "211-Features:\r\n REST STREAM\r\n211 End\r\n",
            (string) $reply
        );
    }

    public function testItAdvertisesAuthTlsWhenFtpsIsEnabled(): void
    {
        $handler = new FeatCommandHandler(true);

        $reply = $handler->handle(Command::parse('FEAT'), new Session());

        $this->assertSame(
            "211-Features:\r\n REST STREAM\r\n AUTH TLS\r\n PBSZ\r\n PROT\r\n211 End\r\n",
            (string) $reply
        );
    }
}
