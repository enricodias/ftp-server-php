<?php

namespace enricodias\FtpServer\Contract;

interface FileReaderInterface
{
    /**
     * Opens a readable stream for the given path, positioned at the given
     * byte offset. Enables REST-based download resume.
     *
     * @return resource
     */
    public function openReadStream(UserInterface $user, string $path, int $offset = 0);

    public function getSize(UserInterface $user, string $path): int;
}
