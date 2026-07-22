<?php

namespace enricodias\FtpServer\Protocol;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;

final class DirectoryChanger
{
    /**
     * @var DirectoryReaderInterface
     */
    private $directoryReader;

    public function __construct(DirectoryReaderInterface $directoryReader)
    {
        $this->directoryReader = $directoryReader;
    }

    public function changeTo(Session $session, string $targetPath): Reply
    {
        $resolved = PathResolver::resolve($session->getWorkingDirectory(), $targetPath);
        $user = $session->getUser();

        if (!$this->directoryReader->exists($user, $resolved)) {
            return Reply::single(550, 'Failed to change directory.');
        }

        if (!$this->directoryReader->isDirectory($user, $resolved)) {
            return Reply::single(550, 'Failed to change directory.');
        }

        $session->setWorkingDirectory($resolved);

        return Reply::single(250, 'Directory successfully changed.');
    }
}
