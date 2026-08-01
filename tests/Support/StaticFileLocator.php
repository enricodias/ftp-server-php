<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\FileLocatorInterface;
use enricodias\FtpServer\Contract\NodeLocationInterface;
use enricodias\FtpServer\Contract\UserInterface;

/**
 * A FileLocatorInterface that always answers with the same, fixed
 * location regardless of user or path, enough to drive a specific PASV
 * guess-vs-reality scenario deterministically in a test (e.g. "this node
 * always reports the file as belonging to node-b", forcing a relay/
 * forward path) without needing a real per-path ownership model.
 */
final class StaticFileLocator implements FileLocatorInterface
{
    /**
     * @var NodeLocationInterface
     */
    private $location;

    public function __construct(NodeLocationInterface $location)
    {
        $this->location = $location;
    }

    public function locate(UserInterface $user, string $path): NodeLocationInterface
    {
        return $this->location;
    }
}
