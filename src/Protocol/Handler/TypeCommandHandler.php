<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class TypeCommandHandler extends AbstractCommandHandler
{
    public function getVerbs(): array
    {
        return ['TYPE'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        $requestedType = \strtoupper(\substr($command->getArgument(), 0, 1));

        if ($requestedType === Session::TYPE_ASCII) {
            $session->setTransferType(Session::TYPE_ASCII);

            return Reply::single(200, 'Switching to ASCII mode.');
        }

        if ($requestedType === Session::TYPE_BINARY) {
            $session->setTransferType(Session::TYPE_BINARY);

            return Reply::single(200, 'Switching to Binary mode.');
        }

        return Reply::single(504, \sprintf('Type not supported: %s.', $command->getArgument()));
    }
}
