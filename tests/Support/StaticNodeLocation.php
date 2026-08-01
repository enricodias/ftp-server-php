<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\NodeLocationInterface;

final class StaticNodeLocation implements NodeLocationInterface
{
    /**
     * @var bool
     */
    private $local;

    /**
     * @var string
     */
    private $nodeId;

    private function __construct(bool $local, string $nodeId)
    {
        $this->local = $local;
        $this->nodeId = $nodeId;
    }

    public static function local(): self
    {
        return new self(true, '');
    }

    public static function remote(string $nodeId): self
    {
        return new self(false, $nodeId);
    }

    public function isLocal(): bool
    {
        return $this->local;
    }

    public function getNodeId(): string
    {
        return $this->nodeId;
    }
}
