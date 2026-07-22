<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class UserCommandHandler implements CommandHandlerInterface
{
    public function getVerbs(): array
    {
        return ['USER'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        if (!$command->hasArgument()) {
            return Reply::single(501, 'Missing username.');
        }

        $session->startLogin($command->getArgument());

        return Reply::single(331, \sprintf('Password required for %s.', $command->getArgument()));
    }
}
