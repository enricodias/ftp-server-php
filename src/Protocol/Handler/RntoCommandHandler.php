<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class RntoCommandHandler extends AbstractCommandHandler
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
        return ['RNTO'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        $renameFrom = $session->getRenameFrom();

        if ($renameFrom === null) {
            return Reply::single(503, 'RNFR required first.');
        }

        if (!$command->hasArgument()) {
            return Reply::single(501, 'Missing destination path.');
        }

        $target = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $this->directoryReader->rename($session->getUser(), $renameFrom, $target);
        } catch (StorageOperationException $exception) {
            $session->setRenameFrom(null);

            return Reply::single(550, $exception->getMessage());
        }

        $session->setRenameFrom(null);

        return Reply::single(250, 'Rename successful.');
    }
}
