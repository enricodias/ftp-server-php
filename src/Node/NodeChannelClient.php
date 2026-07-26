<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\Connector;
use React\Socket\ConnectionInterface;

/**
 * The control-node side of the node coordination channel: connects to a
 * target node's node channel port over TLS and issues a transfer request.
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
     * @return PromiseInterface Resolves with a NodeChannelExchange once the
     *                          storage node has replied to the request (not
     *                          once the whole transfer is done
     * 
     * @see NodeChannelExchange::awaitCompletion()
     */
    public function request(ClusterNode $node, NodeTransferRequest $request): PromiseInterface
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
            function (ConnectionInterface $connection) use ($deferred, $request): void {
                $payload = $request->toArray();
                $payload['secret'] = $this->config->getSharedSecret();

                $connection->write(\json_encode($payload) . "\n");

                $exchange = new NodeChannelExchange($connection);

                $exchange->awaitResponse()->then(
                    function () use ($deferred, $exchange): void {
                        $deferred->resolve($exchange);
                    },
                    function (\Throwable $exception) use ($deferred): void {
                        $deferred->reject($exception);
                    }
                );
            },
            function (\Throwable $exception) use ($deferred): void {
                $deferred->reject($exception);
            }
        );

        return $deferred->promise();
    }
}
