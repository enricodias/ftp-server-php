<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class RmdCommandHandler extends AbstractCommandHandler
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
        return ['RMD', 'XRMD'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        if (!$command->hasArgument()) {
            return Reply::single(501, 'Missing directory name.');
        }

        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $this->directoryReader->deleteDirectory($session->getUser(), $path);
        } catch (StorageOperationException $exception) {
            return Reply::single(550, $exception->getMessage());
        }

        return Reply::single(250, 'Directory removed.');
    }
}
