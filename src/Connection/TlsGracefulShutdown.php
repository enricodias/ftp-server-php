<?php

namespace enricodias\FtpServer\Connection;

use React\Socket\Connection;
use React\Socket\ConnectionInterface;

/**
 * Works around a gap in react/socket: closing a TLS connection (via
 * Connection::close(), which end() eventually triggers once its write
 * buffer drains) calls stream_socket_shutdown() on the raw socket, which
 * does not send a TLS "close_notify" alert first. Strict TLS clients
 * (e.g. FileZilla/) treat that as a truncation attack rather than a
 * normal close, reporting "The TLS connection was non-properly
 * terminated" and discarding whatever data they had just received (a
 * directory listing, a downloaded file, etc), not merely logging a
 * warning.
 *
 * arm() attaches a 'close' listener that, for a TLS connection, calls
 * stream_socket_enable_crypto($stream, false) to send that close_notify.
 * This must run before the stream's own close() reaches its internal
 * fclose(); react/stream's DuplexResourceStream::close() emits 'close'
 * (forwarded up to this Connection) as its very first action, before it
 * calls WritableResourceStream::close() (which does the actual fclose()
 * once its write buffer is empty). Listeners registered here therefore
 * run in that window: after all buffered data has already been flushed
 * to the socket (end()'s own close only triggers once the buffer is
 * empty), but before the resource is destroyed, the correct moment to
 * emit a TLS closure alert as the last record on the connection.
 *
 * stream_socket_enable_crypto() may need more than one call to fully
 * complete its handshake on a non-blocking stream, same as enabling
 * crypto in the first place (see TlsUpgrader). This deliberately does
 * not retry: a single best-effort call reliably queues the small
 * closure-alert record for a normal-sized send buffer, and by this
 * point the connection is going away regardless, so there is nothing
 * useful to do while waiting for a full bidirectional shutdown to
 * complete.
 */
final class TlsGracefulShutdown
{
    public static function arm(ConnectionInterface $connection): void
    {
        $connection->on('close', function () use ($connection): void {
            if (!$connection instanceof Connection) {
                return;
            }

            if (!$connection->encryptionEnabled || !\is_resource($connection->stream)) {
                return;
            }

            // stream_socket_enable_crypto() warns on failure even for
            // expected outcomes (e.g. the peer already went away), and
            // there is nothing to pre-validate for a live handshake call.
            @\stream_socket_enable_crypto($connection->stream, false);
        });
    }
}
