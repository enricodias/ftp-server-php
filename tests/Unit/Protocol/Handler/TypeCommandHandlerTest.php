<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol\Handler;

use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Handler\TypeCommandHandler;
use enricodias\FtpServer\Protocol\Session;
use PHPUnit\Framework\TestCase;

final class TypeCommandHandlerTest extends TestCase
{
    public function testItRequiresAuthentication(): void
    {
        $handler = new TypeCommandHandler();

        $reply = $handler->handle(Command::parse('TYPE I'), new Session());

        $this->assertSame(530, $reply->getCode());
    }

    /**
     * @dataProvider typeProvider
     */
    public function testItSwitchesType(string $argument, string $expectedType): void
    {
        $session = $this->authenticatedSession();
        $handler = new TypeCommandHandler();

        $reply = $handler->handle(Command::parse('TYPE ' . $argument), $session);

        $this->assertSame(200, $reply->getCode());
        $this->assertSame($expectedType, $session->getTransferType());
    }

    public function typeProvider(): array
    {
        return [
            'ascii' => ['A', Session::TYPE_ASCII],
            'binary' => ['I', Session::TYPE_BINARY],
            'lowercase binary' => ['i', Session::TYPE_BINARY],
        ];
    }

    public function testItRejectsAnUnsupportedType(): void
    {
        $handler = new TypeCommandHandler();

        $reply = $handler->handle(Command::parse('TYPE E'), $this->authenticatedSession());

        $this->assertSame(504, $reply->getCode());
    }

    private function authenticatedSession(): Session
    {
        $session = new Session();
        $session->startLogin('test');
        $session->completeLogin($this->createMock(UserInterface::class), true);

        return $session;
    }
}
