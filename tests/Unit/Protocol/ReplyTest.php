<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Protocol\Reply;
use PHPUnit\Framework\TestCase;

final class ReplyTest extends TestCase
{
    public function testASingleLineReply(): void
    {
        $reply = Reply::single(230, 'User logged in.');

        $this->assertSame(230, $reply->getCode());
        $this->assertSame(['230 User logged in.'], $reply->getLines());
        $this->assertSame("230 User logged in.\r\n", (string) $reply);
        $this->assertFalse($reply->shouldCloseConnection());
        $this->assertFalse($reply->shouldStartTls());
    }

    public function testAReplyCanRequestTheConnectionToStartTls(): void
    {
        $reply = Reply::single(234, 'AUTH TLS successful.', false, true);

        $this->assertTrue($reply->shouldStartTls());
        $this->assertFalse($reply->shouldCloseConnection());
    }

    public function testAReplyCanRequestTheConnectionToClose(): void
    {
        $reply = Reply::single(221, 'Goodbye.', true);

        $this->assertTrue($reply->shouldCloseConnection());
    }

    public function testAMultilineReply(): void
    {
        $reply = Reply::multiline(211, 'Features:', ['MDTM', 'REST STREAM'], 'End');

        $expected = "211-Features:\r\n MDTM\r\n REST STREAM\r\n211 End\r\n";

        $this->assertSame($expected, (string) $reply);
    }
}
