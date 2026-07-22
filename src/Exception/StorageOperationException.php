<?php

namespace enricodias\FtpServer\Exception;

/**
 * Thrown by consumer implementations of the storage contracts
 * (DirectoryReaderInterface, FileReaderInterface, FileWriterInterface)
 * to signal an expected failure, such as "not found", "already exists"
 * or "permission denied".
 *
 * The message is relayed back to the FTP client as-is, so it should be
 * written with that audience in mind. Any other exception type thrown
 * from a storage implementation is treated as unexpected and is not
 * caught by the command handlers.
 */
class StorageOperationException extends \RuntimeException
{
}
