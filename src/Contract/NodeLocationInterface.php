<?php

namespace enricodias\FtpServer\Contract;

/**
 * The result of resolving which cluster node owns a given path.
 */
interface NodeLocationInterface
{
    public function isLocal(): bool;

    /**
     * Only meaningful when isLocal() returns false.
     */
    public function getNodeId(): string;
}
