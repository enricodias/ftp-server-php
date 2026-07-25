<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\UserInterface;
use React\Stream\ReadableResourceStream;
use React\Stream\ReadableStreamInterface;

final class InMemoryFileReader implements FileReaderInterface
{
    /**
     * @var InMemoryFilesystem
     */
    private $filesystem;

    public function __construct(InMemoryFilesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    public function openReadStream(UserInterface $user, string $path, int $offset = 0): ReadableStreamInterface
    {
        return new ReadableResourceStream($this->filesystem->openReadResource($path, $offset));
    }

    public function getSize(UserInterface $user, string $path): int
    {
        return $this->filesystem->getSize($path);
    }
}
