<?php

namespace enricodias\FtpServer\Protocol;

use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Exception\StorageOperationException;
use React\Socket\ConnectionInterface;

/**
 * The actual byte-streaming logic behind RETR/STOR/APPE, shared between the
 * local data command handlers (Step 7) and the node coordination channel
 * (Step 8, where a storage node performs the same transfer on behalf of a
 * client connected directly to it rather than to the control node).
 */
final class FileStreamTransfer
{
    /**
     * @param callable $onComplete function(bool $success): void
     * @param callable $onStorageError function(StorageOperationException): void
     */
    public static function retrieve(
        FileReaderInterface $fileReader,
        UserInterface $user,
        string $path,
        int $offset,
        ConnectionInterface $connection,
        callable $onComplete,
        callable $onStorageError
    ): void {
        try {
            $readStream = $fileReader->openReadStream($user, $path, $offset);
        } catch (StorageOperationException $exception) {
            $connection->close();
            $onStorageError($exception);

            return;
        }

        $failed = false;

        $readStream->on('error', function () use (&$failed, $connection): void {
            $failed = true;
            $connection->close();
        });

        $connection->on('close', function () use (&$failed, $onComplete): void {
            $onComplete(!$failed);
        });

        $readStream->pipe($connection);
    }

    /**
     * @param callable $onComplete function(bool $success): void
     * @param callable $onStorageError function(StorageOperationException): void
     */
    public static function store(
        FileWriterInterface $fileWriter,
        UserInterface $user,
        string $path,
        bool $append,
        ConnectionInterface $connection,
        callable $onComplete,
        callable $onStorageError
    ): void {
        try {
            $writeStream = $fileWriter->openWriteStream($user, $path, $append);
        } catch (StorageOperationException $exception) {
            $connection->close();
            $onStorageError($exception);

            return;
        }

        $failed = false;

        $connection->on('error', function () use (&$failed): void {
            $failed = true;
        });

        $connection->on('close', function () use (&$failed, $onComplete, $writeStream): void {
            $writeStream->end();
            $onComplete(!$failed);
        });

        $connection->pipe($writeStream);
    }
}
