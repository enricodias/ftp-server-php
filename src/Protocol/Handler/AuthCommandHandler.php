<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class AuthCommandHandler implements CommandHandlerInterface
{
    /**
     * @var bool
     */
    private $ftpsEnabled;

    public function __construct(bool $ftpsEnabled)
    {
        $this->ftpsEnabled = $ftpsEnabled;
    }

    public function getVerbs(): array
    {
        return ['AUTH'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        if (!$this->ftpsEnabled) {
            return Reply::single(502, 'TLS is not supported.');
        }

        if (\strtoupper($command->getArgument()) !== 'TLS') {
            return Reply::single(504, 'Only AUTH TLS is supported.');
        }

        if ($session->isSecure()) {
            return Reply::single(234, 'Already using TLS.');
        }

        return Reply::single(234, 'AUTH TLS successful.', false, true);
    }
}
