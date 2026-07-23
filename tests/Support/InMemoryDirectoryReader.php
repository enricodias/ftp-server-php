<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;

final class InMemoryDirectoryReader implements DirectoryReaderInterface
{
    /**
     * @var InMemoryFilesystem
     */
    private $filesystem;

    public function __construct(InMemoryFilesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    public function list(UserInterface $user, string $path): iterable
    {
        return $this->filesystem->list($path);
    }

    public function exists(UserInterface $user, string $path): bool
    {
        return $this->filesystem->exists($path);
    }

    public function isDirectory(UserInterface $user, string $path): bool
    {
        return $this->filesystem->isDirectory($path);
    }

    public function createDirectory(UserInterface $user, string $path): void
    {
        $this->filesystem->createDirectory($path);
    }

    public function deleteDirectory(UserInterface $user, string $path): void
    {
        $this->filesystem->deleteDirectory($path);
    }

    public function rename(UserInterface $user, string $fromPath, string $toPath): void
    {
        $this->filesystem->rename($fromPath, $toPath);
    }
}
