<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Contract\UserInterface;
use React\Stream\WritableResourceStream;
use React\Stream\WritableStreamInterface;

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

    public function openWriteStream(UserInterface $user, string $path, bool $append = false): WritableStreamInterface
    {
        return new WritableResourceStream($this->filesystem->openWriteResource($path, $append));
    }

    public function delete(UserInterface $user, string $path): void
    {
        $this->filesystem->deleteFile($path);
    }
}