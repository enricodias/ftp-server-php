<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use React\Socket\ConnectionInterface;

final class RetrCommandHandler extends AbstractDataCommandHandler
{
    /**
     * @var FileReaderInterface
     */
    private $fileReader;

    public function __construct(FileReaderInterface $fileReader)
    {
        $this->fileReader = $fileReader;
    }

    public function getVerbs(): array
    {
        return ['RETR'];
    }

    protected function openingMessage(Command $command, Session $session): string
    {
        return 'Opening binary mode data connection for file transfer.';
    }

    protected function transfer(Command $command, Session $session, int $restartOffset, ConnectionInterface $connection, callable $sendReply): void
    {
        if (!$command->hasArgument()) {
            $connection->close();
            $sendReply(Reply::single(501, 'Missing file name.'));

            return;
        }

        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $readStream = $this->fileReader->openReadStream($session->getUser(), $path, $restartOffset);
        } catch (StorageOperationException $exception) {
            $connection->close();
            $sendReply(Reply::single(550, $exception->getMessage()));

            return;
        }

        $failed = false;

        $readStream->on('error', function () use (&$failed, $connection): void {
            $failed = true;
            $connection->close();
        });

        $connection->on('close', function () use ($sendReply, &$failed): void {
            if ($failed) {
                $sendReply(Reply::single(426, 'Connection closed; transfer aborted.'));

                return;
            }

            $sendReply(Reply::single(226, 'Transfer complete.'));
        });

        $readStream->pipe($connection);
    }
}
