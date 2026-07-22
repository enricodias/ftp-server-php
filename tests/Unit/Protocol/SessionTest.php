<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    public function testANewSessionIsNotAuthenticated(): void
    {
        $session = new Session();

        $this->assertFalse($session->isAuthenticated());
        $this->assertSame('/', $session->getWorkingDirectory());
        $this->assertSame(Session::TYPE_ASCII, $session->getTransferType());
        $this->assertNull($session->getRenameFrom());
        $this->assertSame(0, $session->getRestartOffset());
    }

    public function testGetUserThrowsWhenNotAuthenticated(): void
    {
        $session = new Session();

        $this->expectException(\LogicException::class);

        $session->getUser();
    }

    public function testCompleteLoginAuthenticatesTheSession(): void
    {
        $session = new Session();
        $user = $this->createMock(UserInterface::class);

        $session->startLogin('user');
        $session->completeLogin($user, false);

        $this->assertTrue($session->isAuthenticated());
        $this->assertSame($user, $session->getUser());
        $this->assertFalse($session->shouldValidateClientIp());
        $this->assertNull($session->getPendingUsername());
    }

    public function testFailLoginClearsThePendingUsername(): void
    {
        $session = new Session();

        $session->startLogin('user');
        $session->failLogin();

        $this->assertNull($session->getPendingUsername());
        $this->assertFalse($session->isAuthenticated());
    }
}
