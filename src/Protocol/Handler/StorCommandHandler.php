<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use React\Socket\ConnectionInterface;

final class StorCommandHandler extends AbstractDataCommandHandler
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
        return ['STOR', 'APPE'];
    }

    protected function openingMessage(Command $command, Session $session): string
    {
        return 'Ok to send data.';
    }

    protected function transfer(Command $command, Session $session, int $restartOffset, ConnectionInterface $connection, callable $sendReply): void
    {
        if (!$command->hasArgument()) {
            $connection->close();
            $sendReply(Reply::single(501, 'Missing file name.'));

            return;
        }

        $isAppend = $command->getVerb() === 'APPE';

        // FileWriterInterface only supports "start fresh" or "append at the
        // current end" (a boolean), not an arbitrary byte offset. REST+STOR
        // (resume an upload at a specific offset) cannot be represented by
        // that contract, so it is rejected explicitly rather than silently
        // ignored, which could otherwise look like a successful resume to
        // the client while actually overwriting the file from scratch.
        if (!$isAppend && $restartOffset > 0) {
            $connection->close();
            $sendReply(Reply::single(502, 'REST is not supported for STOR; use APPE to resume an upload.'));

            return;
        }

        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $writeStream = $this->fileWriter->openWriteStream($session->getUser(), $path, $isAppend);
        } catch (StorageOperationException $exception) {
            $connection->close();
            $sendReply(Reply::single(550, $exception->getMessage()));

            return;
        }

        $failed = false;

        $connection->on('error', function () use (&$failed): void {
            $failed = true;
        });

        $connection->on('close', function () use ($sendReply, &$failed, $writeStream): void {
            $writeStream->end();

            if ($failed) {
                $sendReply(Reply::single(426, 'Connection closed; transfer aborted.'));

                return;
            }

            $sendReply(Reply::single(226, 'Transfer complete.'));
        });

        $connection->pipe($writeStream);
    }
}
