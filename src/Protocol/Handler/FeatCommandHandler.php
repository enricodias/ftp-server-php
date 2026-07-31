<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class FeatCommandHandler implements CommandHandlerInterface
{
    /**
     * @var bool
     */
    private $ftpsEnabled;

    public function __construct(bool $ftpsEnabled = false)
    {
        $this->ftpsEnabled = $ftpsEnabled;
    }

    public function getVerbs(): array
    {
        return ['FEAT'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $features = ['REST STREAM'];

        if ($this->ftpsEnabled) {
            $features[] = 'AUTH TLS';
            $features[] = 'PBSZ';
            $features[] = 'PROT';
        }

        return Reply::multiline(211, 'Features:', $features, 'End');
    }
}
