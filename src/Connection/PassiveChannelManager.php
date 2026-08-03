<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Protocol\Reply;
use React\EventLoop\Loop;
use React\Promise\PromiseInterface;
use React\Socket\SecureServer;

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
     * @var TlsCertificate|null
     */
    private $tls;

    /**
     * @var PassiveListener|null
     */
    private $pending;

    public function __construct(PortRange $portRange, int $listenerTimeout, ?TlsCertificate $tls = null)
    {
        $this->portRange = $portRange;
        $this->listenerTimeout = $listenerTimeout;
        $this->tls = $tls;
    }

    /**
     * @param bool $secure Wraps the listener in TLS (PROT P), so the data
     *                      connection is encrypted from the moment the
     *                      client connects, mirroring how FTPS data
     *                      connections are always TLS-from-accept (there is
     *                      no STARTTLS-style negotiation on a data channel).
     */
    public function open(string $advertisedHost, bool $secure = false): Reply
    {
        $this->cancelPending();

        $tcpServer = PassivePortBinder::bind($this->portRange);

        if ($secure) {
            if ($this->tls === null) {
                throw new \RuntimeException('Cannot open a secure passive listener without a TLS certificate configured.');
            }

            $tcpServer = new SecureServer($tcpServer, Loop::get(), $this->tls->toStreamContext());
        }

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
            // Nobody may ever call takePendingConnection() for this
            // listener (e.g. the client disconnects, or sends a new PASV,
            // without ever following up with a data command). Attaching a
            // silent handler so discarding it here doesn't surface as an
            // unhandled promise rejection.
            $this->pending->promise()->then(null, function (): void {
            });

            $this->pending->cancel();
            $this->pending = null;
        }
    }
}
