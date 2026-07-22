<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class PwdCommandHandler extends AbstractCommandHandler
{
    public function getVerbs(): array
    {
        return ['PWD', 'XPWD'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        $escapedPath = \str_replace('"', '""', $session->getWorkingDirectory());

        return Reply::single(257, \sprintf('"%s" is the current directory.', $escapedPath));
    }
}
