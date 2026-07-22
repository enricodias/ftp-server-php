<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class CommandProcessorTest extends TestCase
{
    public function testItDispatchesToTheMatchingHandler(): void
    {
        $handler = $this->createMock(CommandHandlerInterface::class);
        $handler->method('getVerbs')->willReturn(['NOOP']);
        $handler->expects($this->once())
            ->method('handle')
            ->willReturn(Reply::single(200, 'OK.'));

        $processor = new CommandProcessor([$handler]);
        $reply = $processor->process('NOOP', new Session());

        $this->assertSame(200, $reply->getCode());
    }

    public function testItRepliesWithNotImplementedForAnUnknownVerb(): void
    {
        $processor = new CommandProcessor([]);
        $reply = $processor->process('BOGUS', new Session());

        $this->assertSame(502, $reply->getCode());
    }

    public function testAHandlerCanRegisterMultipleVerbs(): void
    {
        $handler = $this->createMock(CommandHandlerInterface::class);
        $handler->method('getVerbs')->willReturn(['PWD', 'XPWD']);
        $handler->method('handle')->willReturn(Reply::single(257, '"/" is the current directory.'));

        $processor = new CommandProcessor([$handler]);

        $this->assertSame(257, $processor->process('PWD', new Session())->getCode());
        $this->assertSame(257, $processor->process('XPWD', new Session())->getCode());
    }
}
