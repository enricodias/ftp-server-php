<?php

namespace enricodias\FtpServer\Contract;

use enricodias\FtpServer\Exception\StorageOperationException;

/**
 * Manages folder hierarchy and path-level operations shared by files and
 * folders alike (existence checks, type checks, and rename/move, since the
 * server itself does not need to know whether a path is a file or a folder
 * to relocate it).
 */
interface DirectoryReaderInterface
{
    /**
     * @return iterable<DirectoryEntryInterface>
     */
    public function list(UserInterface $user, string $path): iterable;

    public function exists(UserInterface $user, string $path): bool;

    public function isDirectory(UserInterface $user, string $path): bool;

    /**
     * @throws StorageOperationException
     */
    public function createDirectory(UserInterface $user, string $path): void;

    /**
     * @throws StorageOperationException
     */
    public function deleteDirectory(UserInterface $user, string $path): void;

    /**
     * @throws StorageOperationException
     */
    public function rename(UserInterface $user, string $fromPath, string $toPath): void;
}
