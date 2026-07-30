<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Protocol\Reply;
use React\Promise\PromiseInterface;

/**
 * Owns the passive-mode listener lifecycle for a single control connection:
 * opening a new listener on PASV (replacing any unused previous one), and
 * handing off its eventual data connection to whichever data command
 * follows.
 */
final class PassiveChannelManager
{
    /**
     * @var PortRange
     */
    private $portRange;

    /**
     * @var int
     */
    private $listenerTimeout;

    /**
     * @var PassiveListener|null
     */
    private $pending;

    public function __construct(PortRange $portRange, int $listenerTimeout)
    {
        $this->portRange = $portRange;
        $this->listenerTimeout = $listenerTimeout;
    }

    public function open(string $advertisedHost): Reply
    {
        $this->cancelPending();

        $tcpServer = PassivePortBinder::bind($this->portRange);
        $this->pending = new PassiveListener($tcpServer, $this->listenerTimeout);

        return Reply::single(227, PasvReplyFormatter::format($advertisedHost, $this->pending->getPort()));
    }

    /**
     * Returns null when no PASV has been requested yet (or its listener was
     * already consumed by a previous data command). The returned promise
     * may still later reject (the client never actually connects
     * within the timeout).
     */
    public function takePendingConnection(): ?PromiseInterface
    {
        if ($this->pending === null) {
            return null;
        }

        $listener = $this->pending;
        $this->pending = null;

        return $listener->promise();
    }

    public function cancelPending(): void
    {
        if ($this->pending !== null) {
            $this->pending->cancel();
            $this->pending = null;
        }
    }
}
