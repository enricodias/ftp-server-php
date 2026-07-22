<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class RestCommandHandler extends AbstractCommandHandler
{
    public function getVerbs(): array
    {
        return ['REST'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        if (!\ctype_digit($command->getArgument())) {
            return Reply::single(501, 'Invalid restart offset.');
        }

        $session->setRestartOffset((int) $command->getArgument());

        return Reply::single(350, \sprintf('Restarting at %s. Send STOR or RETR to initiate transfer.', $command->getArgument()));
    }
}
