<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\TlsCertificate;
use React\EventLoop\Loop;
use React\Promise\PromiseInterface;
use React\Socket\Connection;
use React\Socket\ConnectionInterface;
use React\Socket\StreamEncryption;
use function React\Promise\reject;

/**
 * Upgrades an already-connected plaintext socket to TLS in place (a
 * STARTTLS-style handshake). Used for explicit FTPS: AUTH TLS on the
 * control connection and PROT P on data connections.
 *
 * React\Socket only exposes SecureServer, which negotiates TLS starting
 * from the first byte of a freshly accepted connection; it has no public
 * API for encrypting a stream that is already open. StreamEncryption is
 * the internal class SecureServer itself delegates to for that
 * handshake, so this class reuses it directly instead of reimplementing
 * the stream_socket_enable_crypto() retry loop.
 *
 * React\Socket\StreamEncryption is marked as internal and is not covered
 * by react/socket's semver guarantees. Re-check this class against
 * SecureServer's implementation whenever react/socket is upgraded. If
 * StreamEncryption is ever removed, the fallback is to reimplement the
 * retry loop around stream_socket_enable_crypto() directly.
 */
final class TlsUpgrader
{
    /**
     * @var array<string, string>
     */
    private $context;

    public function __construct(TlsCertificate $tls)
    {
        $this->context = $tls->toStreamContext();
    }

    public function upgrade(ConnectionInterface $connection): PromiseInterface
    {
        if (!$connection instanceof Connection) {
            return reject(new \RuntimeException('Cannot upgrade a non-TCP connection to TLS.'));
        }

        foreach ($this->context as $name => $value) {
            \stream_context_set_option($connection->stream, 'ssl', $name, $value);
        }

        $encryption = new StreamEncryption(Loop::get(), true);

        return $encryption->enable($connection);
    }
}
