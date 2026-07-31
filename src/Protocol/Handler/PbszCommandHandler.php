<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class PbszCommandHandler implements CommandHandlerInterface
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
        return ['PBSZ'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        if (!$this->ftpsEnabled) {
            return Reply::single(502, 'TLS is not supported.');
        }

        if ($command->getArgument() !== '0') {
            return Reply::single(501, 'PBSZ must be 0.');
        }

        return Reply::single(200, 'PBSZ set to 0.');
    }
}
