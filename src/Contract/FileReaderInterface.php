<?php

namespace enricodias\FtpServer\Contract;

use React\Stream\ReadableStreamInterface;

interface FileReaderInterface
{
    /**
     * Opens a readable stream for the given path, positioned at the given
     * byte offset (enables REST-based download resume).
     *
     * If the backend is a real file on disk, this is typically just
     * `return new React\Stream\ReadableResourceStream($resource);` around
     * an fseek'd fopen() handle. A backend with no local file at all (an
     * S3 or similar API) can implement ReadableStreamInterface directly
     * around its own chunked/async read, or feed a React\Stream\ThroughStream
     * as chunks arrive. No PHP stream resource is required either way.
     */
    public function openReadStream(UserInterface $user, string $path, int $offset = 0): ReadableStreamInterface;

    public function getSize(UserInterface $user, string $path): int;
}
