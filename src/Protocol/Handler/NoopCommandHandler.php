<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class NoopCommandHandler implements CommandHandlerInterface
{
    public function getVerbs(): array
    {
        return ['NOOP'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        return Reply::single(200, 'OK.');
    }
}
