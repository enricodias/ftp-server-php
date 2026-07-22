<?php

namespace enricodias\FtpServer\Contract;

interface FileWriterInterface
{
    /**
     * Opens a writable stream for the given path. When $append is true, the
     * stream must write starting at the file's current end, enabling
     * APPE-based upload resume.
     *
     * @return resource
     */
    public function openWriteStream(UserInterface $user, string $path, bool $append = false);

    public function delete(UserInterface $user, string $path): void;
}
