<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

abstract class AbstractCommandHandler implements CommandHandlerInterface
{
    protected function requireAuthentication(Session $session): ?Reply
    {
        if ($session->isAuthenticated()) {
            return null;
        }

        return Reply::single(530, 'Please login with USER and PASS.');
    }
}
