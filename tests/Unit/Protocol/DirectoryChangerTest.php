<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\DirectoryChanger;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class DirectoryChangerTest extends TestCase
{
    public function testItChangesToAnExistingDirectory(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(true);
        $directoryReader->method('isDirectory')->willReturn(true);

        $session = $this->authenticatedSession();
        $changer = new DirectoryChanger($directoryReader);

        $reply = $changer->changeTo($session, 'reports');

        $this->assertSame(250, $reply->getCode());
        $this->assertSame('/reports', $session->getWorkingDirectory());
    }

    public function testItFailsWhenThePathDoesNotExist(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(false);

        $session = $this->authenticatedSession();
        $changer = new DirectoryChanger($directoryReader);

        $reply = $changer->changeTo($session, 'reports');

        $this->assertSame(550, $reply->getCode());
        $this->assertSame('/', $session->getWorkingDirectory());
    }

    public function testItFailsWhenThePathIsNotADirectory(): void
    {
        $directoryReader = $this->createMock(DirectoryReaderInterface::class);
        $directoryReader->method('exists')->willReturn(true);
        $directoryReader->method('isDirectory')->willReturn(false);

        $session = $this->authenticatedSession();
        $changer = new DirectoryChanger($directoryReader);

        $reply = $changer->changeTo($session, 'reports.txt');

        $this->assertSame(550, $reply->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('user');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
