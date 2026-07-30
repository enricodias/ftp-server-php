<?php

namespace enricodias\FtpServer\Node;

use React\Socket\ConnectionInterface;

/**
 * Bidirectionally pipes two connections into each other, used whenever a
 * node has to relay a transfer it cannot serve directly: either the
 * control node relaying between its own client-facing data connection and
 * a storage node it just brokered a connection to, or a storage node doing
 * the same thing on the control node's behalf after a wrong node guess.
 *
 * When either side closes, the other is ended gracefully (end(), not an
 * abrupt close()). When one side closes right after finishing a short transfer,
 * pipe()'s own writes into the other side may still be in flight/buffered at
 * that instant. An abrupt close() on the other side can discard that
 * not-yet-flushed data outright; end() lets pending writes flush before the
 * connection actually closes.
 */
final class NodeRelay
{
    /**
     * @param callable $onComplete function(bool $success): void
     */
    public static function relay(ConnectionInterface $a, ConnectionInterface $b, callable $onComplete): void
    {
        $failed = false;
        $settled = false;

        $settle = function () use (&$failed, &$settled, $onComplete): void {
            if ($settled) {
                return;
            }

            $settled = true;
            $onComplete(!$failed);
        };

        $a->on('error', function () use (&$failed): void {
            $failed = true;
        });

        $b->on('error', function () use (&$failed): void {
            $failed = true;
        });

        $a->pipe($b);
        $b->pipe($a);

        $a->on('close', function () use ($b, $settle): void {
            $b->end();
            $settle();
        });

        $b->on('close', function () use ($a, $settle): void {
            $a->end();
            $settle();
        });
    }
}
