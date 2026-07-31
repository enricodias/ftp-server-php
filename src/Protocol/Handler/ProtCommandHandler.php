<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class ProtCommandHandler implements CommandHandlerInterface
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
        return ['PROT'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        if (!$this->ftpsEnabled) {
            return Reply::single(502, 'TLS is not supported.');
        }

        $level = \strtoupper($command->getArgument());

        if ($level !== Session::PROTECTION_CLEAR && $level !== Session::PROTECTION_PRIVATE) {
            return Reply::single(504, 'Only PROT C and PROT P are supported.');
        }

        if ($level === Session::PROTECTION_PRIVATE && !$session->isSecure()) {
            return Reply::single(503, 'AUTH TLS is required before PROT P.');
        }

        $session->setDataProtectionLevel($level);

        return Reply::single(200, \sprintf('Protection level set to %s.', $level));
    }
}
