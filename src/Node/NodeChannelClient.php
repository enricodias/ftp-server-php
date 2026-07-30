<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\Connector;
use React\Socket\ConnectionInterface;

/**
 * Connects to a target node's node channel port over TLS and starts an
 * exchange: sends the "open" message immediately, and lets the caller send
 * the "proceed"/"forward" instruction whenever it actually knows it
 * (immediately, for an already-known transfer, or later, for a
 * speculative guess made before the requested path was known).
 *
 * Used by both the control node (to broker or relay a transfer) and, when
 * a storage node has to forward a wrongly-guessed request onward, by that
 * storage node acting as a relay-initiator. Any node can call any other
 * node, including the one it received a request from.
 */
final class NodeChannelClient
{
    /**
     * @var Config
     */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @return PromiseInterface Resolves with a NodeChannelExchange once
     *                          connected and the "open" message has been
     *                          sent, not once a response has arrived; call
     *                          awaitResponse() on the exchange for that.
     */
    public function open(ClusterNode $node): PromiseInterface
    {
        $deferred = new Deferred();

        // Peer verification is intentionally disabled: nodes connect to
        // each other by IP (not hostname), and authentication here is via
        // the shared secret + IP allowlist, not TLS certificate trust. TLS
        // is used purely for wire confidentiality.
        $connector = new Connector([
            'tls' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ]);

        $uri = 'tls://' . $node->getIp() . ':' . $this->config->getNodeChannelPort();

        $connector->connect($uri)->then(
            function (ConnectionInterface $connection) use ($deferred): void {
                $connection->write(\json_encode([
                    'type' => 'open',
                    'secret' => $this->config->getSharedSecret(),
                ]) . "\n");

                $deferred->resolve(new NodeChannelExchange($connection));
            },
            function (\Throwable $exception) use ($deferred): void {
                $deferred->reject($exception);
            }
        );

        return $deferred->promise();
    }
}
