<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;

final class InMemoryFileWriter implements FileWriterInterface
{
    /**
     * @var InMemoryFilesystem
     */
    private $filesystem;

    public function __construct(InMemoryFilesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Nothing calls this yet (STOR/APPE land in Step 7), so this does not
     * actually capture written bytes back into the filesystem yet. It just
     * registers the path as an existing empty file so other operations
     * (exists, rename, delete) behave correctly in the meantime. Revisit
     * once the transfer plumbing exists.
     */
    public function openWriteStream(UserInterface $user, string $path, bool $append = false)
    {
        if (!$append || !$this->filesystem->exists($path)) {
            $this->filesystem->createFile($path);
        }

        return \fopen('php://memory', 'r+');
    }

    public function delete(UserInterface $user, string $path): void
    {
        $this->filesystem->deleteFile($path);
    }
}
