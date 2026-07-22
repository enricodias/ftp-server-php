<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class QuitCommandHandler implements CommandHandlerInterface
{
    public function getVerbs(): array
    {
        return ['QUIT'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        return Reply::single(221, 'Goodbye.', true);
    }
}
