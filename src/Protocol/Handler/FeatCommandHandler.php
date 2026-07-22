<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class FeatCommandHandler implements CommandHandlerInterface
{
    public function getVerbs(): array
    {
        return ['FEAT'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        return Reply::multiline(211, 'Features:', ['REST STREAM'], 'End');
    }
}
