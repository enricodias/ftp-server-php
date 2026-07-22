<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\DirectoryChanger;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class CwdCommandHandler extends AbstractCommandHandler
{
    /**
     * @var DirectoryChanger
     */
    private $directoryChanger;

    public function __construct(DirectoryReaderInterface $directoryReader)
    {
        $this->directoryChanger = new DirectoryChanger($directoryReader);
    }

    public function getVerbs(): array
    {
        return ['CWD'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        return $this->directoryChanger->changeTo($session, $command->getArgument());
    }
}
