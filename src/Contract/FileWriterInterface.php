<?php

namespace enricodias\FtpServer\Contract;

use enricodias\FtpServer\Exception\StorageOperationException;
use React\Stream\WritableStreamInterface;

interface FileWriterInterface
{
    /**
     * Opens a writable stream for the given path. When $append is true, the
     * stream must write starting at the file's current end, enabling
     * APPE-based upload resume.
     *
     * If the backend is a real file on disk, this is typically just
     * `return new React\Stream\WritableResourceStream($resource);` around
     * an fopen() handle. A backend with no local file at all (an S3 or
     * similar API) can implement WritableStreamInterface directly around
     * its own upload call, or use a React\Stream\ThroughStream and consume
     * chunks from it as they arrive. No PHP stream resource is required either way.
     */
    public function openWriteStream(UserInterface $user, string $path, bool $append = false): WritableStreamInterface;

    /**
     * @throws StorageOperationException
     */
    public function delete(UserInterface $user, string $path): void;
}
