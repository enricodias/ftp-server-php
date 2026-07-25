<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\DataCommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use React\Promise\PromiseInterface;
use React\Socket\ConnectionInterface;

abstract class AbstractDataCommandHandler implements DataCommandHandlerInterface
{
    public function handle(Command $command, Session $session, int $restartOffset, PromiseInterface $dataConnection, callable $sendReply): void
    {
        $sendReply(Reply::single(150, $this->openingMessage($command, $session)));

        $dataConnection->then(
            function (ConnectionInterface $connection) use ($command, $session, $restartOffset, $sendReply): void {
                $this->transfer($command, $session, $restartOffset, $connection, $sendReply);
            },
            function (\Throwable $exception) use ($sendReply): void {
                $sendReply(Reply::single(425, "Can't open data connection."));
            }
        );
    }

    abstract protected function openingMessage(Command $command, Session $session): string;

    abstract protected function transfer(Command $command, Session $session, int $restartOffset, ConnectionInterface $connection, callable $sendReply): void;
}
