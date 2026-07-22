<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class RnfrCommandHandler extends AbstractCommandHandler
{
    /**
     * @var DirectoryReaderInterface
     */
    private $directoryReader;

    public function __construct(DirectoryReaderInterface $directoryReader)
    {
        $this->directoryReader = $directoryReader;
    }

    public function getVerbs(): array
    {
        return ['RNFR'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        if (!$command->hasArgument()) {
            return Reply::single(501, 'Missing path.');
        }

        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        if (!$this->directoryReader->exists($session->getUser(), $path)) {
            return Reply::single(550, 'No such file or directory.');
        }

        $session->setRenameFrom($path);

        return Reply::single(350, 'Ready for RNTO.');
    }
}
