<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class DeleCommandHandler extends AbstractCommandHandler
{
    /**
     * @var FileWriterInterface
     */
    private $fileWriter;

    public function __construct(FileWriterInterface $fileWriter)
    {
        $this->fileWriter = $fileWriter;
    }

    public function getVerbs(): array
    {
        return ['DELE'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $authError = $this->requireAuthentication($session);

        if ($authError !== null) {
            return $authError;
        }

        if (!$command->hasArgument()) {
            return Reply::single(501, 'Missing file name.');
        }

        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $this->fileWriter->delete($session->getUser(), $path);
        } catch (StorageOperationException $exception) {
            return Reply::single(550, $exception->getMessage());
        }

        return Reply::single(250, 'File deleted.');
    }
}
