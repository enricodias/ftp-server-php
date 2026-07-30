<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Node\NodePreferenceCache;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\PassCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class PassCommandHandlerTest extends TestCase
{
    public function testItRequiresUserFirst(): void
    {
        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $handler = new PassCommandHandler($authenticator, new NodePreferenceCache());

        $reply = $handler->handle(Command::parse('PASS secret'), new Session());

        $this->assertSame(503, $reply->getCode());
    }

    public function testItLogsTheUserInOnSuccess(): void
    {
        $user = $this->createMock(UserInterface::class);
        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(true);

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->with('test', 'secret')->willReturn($authResult);

        $session = new Session();
        $session->startLogin('test');

        $handler = new PassCommandHandler($authenticator, new NodePreferenceCache());
        $reply = $handler->handle(Command::parse('PASS secret'), $session);

        $this->assertSame(230, $reply->getCode());
        $this->assertTrue($session->isAuthenticated());
        $this->assertSame($user, $session->getUser());
    }

    public function testItRejectsAnIncorrectPassword(): void
    {
        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(false);

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $session = new Session();
        $session->startLogin('test');

        $handler = new PassCommandHandler($authenticator, new NodePreferenceCache());
        $reply = $handler->handle(Command::parse('PASS wrong'), $session);

        $this->assertSame(530, $reply->getCode());
        $this->assertFalse($session->isAuthenticated());
        $this->assertNull($session->getPendingUsername());
    }

    public function testItSeedsTheNodePreferenceCacheFromThePreferredNodeHint(): void
    {
        $user = $this->createMock(UserInterface::class);
        $user->method('getIdentifier')->willReturn('user');

        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(true);
        $authResult->method('getPreferredNodeId')->willReturn('node-b');

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $nodePreferenceCache = new NodePreferenceCache();
        $session = new Session();
        $session->startLogin('user');

        $handler = new PassCommandHandler($authenticator, $nodePreferenceCache);
        $handler->handle(Command::parse('PASS secret'), $session);

        $this->assertSame('node-b', $nodePreferenceCache->getPreferredNode('user'));
    }

    public function testItDoesNotOverrideAnAlreadyKnownPreference(): void
    {
        $user = $this->createMock(UserInterface::class);
        $user->method('getIdentifier')->willReturn('user');

        $authResult = $this->createMock(AuthResultInterface::class);
        $authResult->method('isAuthenticated')->willReturn(true);
        $authResult->method('getUser')->willReturn($user);
        $authResult->method('shouldValidateClientIp')->willReturn(true);
        $authResult->method('getPreferredNodeId')->willReturn('node-b');

        $authenticator = $this->createMock(AuthenticatorInterface::class);
        $authenticator->method('authenticate')->willReturn($authResult);

        $nodePreferenceCache = new NodePreferenceCache();
        $nodePreferenceCache->remember('user', null);

        $session = new Session();
        $session->startLogin('user');

        $handler = new PassCommandHandler($authenticator, $nodePreferenceCache);
        $handler->handle(Command::parse('PASS secret'), $session);

        $this->assertNull($nodePreferenceCache->getPreferredNode('user'));
    }
}
