<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Contract\FileLocatorInterface;
use enricodias\FtpServer\Contract\NodeLocationInterface;
use enricodias\FtpServer\Contract\UserInterface;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelExchange;
use enricodias\FtpServer\Node\NodePreferenceCache;
use enricodias\FtpServer\Node\NodeRelay;
use enricodias\FtpServer\Node\NodeTransferInstruction;
use enricodias\FtpServer\Node\NodeTransferResponse;
use enricodias\FtpServer\Protocol\Reply;
use Psr\Log\LoggerInterface;
use React\Promise\PromiseInterface;
use React\Socket\Connector;
use React\Socket\ConnectionInterface;

use function React\Promise\resolve;

/**
 * Owns passive-mode routing for a single control connection in a
 * clustered deployment: decides, at PASV time, whether to open a local
 * listener or speculatively broker one on another node (per
 * NodePreferenceCache) and then, once the actual data command is known,
 * resolves the real answer via FileLocatorInterface and drives whichever
 * of the four outcomes applies; confirmed local, confirmed remote,
 * relay (guessed local but actually remote), or forward (guessed a node
 * that turned out to be wrong).
 *
 * Only constructed when Config::isClusteringEnabled(). The non-clustered
 * path in ControlConnection never touches this class at all and behaves
 * exactly as it did before this existed.
 */
final class PassiveRouter
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var PassiveChannelManager
     */
    private $passiveChannelManager;

    /**
     * @var NodeChannelClient
     */
    private $nodeChannelClient;

    /**
     * @var NodePreferenceCache
     */
    private $nodePreferenceCache;

    /**
     * @var FileLocatorInterface
     */
    private $fileLocator;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var string|null
     */
    private $mode;

    /**
     * @var NodeChannelExchange|null
     */
    private $pendingExchange;

    /**
     * @var string|null
     */
    private $guessedNodeId;

    public function __construct(
        Config $config,
        PassiveChannelManager $passiveChannelManager,
        NodeChannelClient $nodeChannelClient,
        NodePreferenceCache $nodePreferenceCache,
        FileLocatorInterface $fileLocator,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->passiveChannelManager = $passiveChannelManager;
        $this->nodeChannelClient = $nodeChannelClient;
        $this->nodePreferenceCache = $nodePreferenceCache;
        $this->fileLocator = $fileLocator;
        $this->logger = $logger;
    }

    /**
     * @return PromiseInterface Resolves with the 227/425 Reply to send.
     */
    public function openPassive(string $userIdentifier, string $advertisedHost, bool $secure = false): PromiseInterface
    {
        $this->reset();

        $preferredNodeId = $this->nodePreferenceCache->getPreferredNode($userIdentifier);

        if ($preferredNodeId === null) {
            return $this->openLocal($userIdentifier, $advertisedHost, $secure);
        }

        try {
            $targetNode = $this->config->getNode($preferredNodeId);
        } catch (\Throwable $exception) {
            // Stale/unknown node id (e.g. cluster membership changed) - fall
            // back to a local guess rather than fail the whole command.
            return $this->openLocal($userIdentifier, $advertisedHost, $secure);
        }

        $this->mode = 'remote';
        $this->guessedNodeId = $preferredNodeId;

        return $this->openRemote($targetNode, $secure);
    }

    /**
     * @param callable $onLocal function(PromiseInterface $dataConnection): void
     *                          caller should proceed with its own normal local
     *                          transfer logic (unchanged from the non-clustered path).
     * @param callable $sendReply function(Reply): void
     */
    public function resolveDataCommand(
        UserInterface $user,
        string $operation,
        string $path,
        int $offset,
        string $clientIp,
        bool $validateClientIp,
        callable $onLocal,
        callable $sendReply
    ): void {
        $fileLocator = $this->fileLocator;
        $mode = $this->mode;

        if ($mode === null) {
            $sendReply(Reply::single(425, 'Use PASV first.'));

            return;
        }

        if ($mode === 'local') {
            $localConnection = $this->passiveChannelManager->takePendingConnection();
            $this->reset();

            if ($localConnection === null) {
                $sendReply(Reply::single(425, 'Use PASV first.'));

                return;
            }

            if ($operation === 'LIST') {
                $onLocal($localConnection);

                return;
            }

            $location = $fileLocator->locate($user, $path);
            $this->rememberLocation($user, $location);

            if ($location->isLocal()) {
                $onLocal($localConnection);

                return;
            }

            $this->relay($localConnection, $location->getNodeId(), $operation, $path, $offset, $user->getIdentifier(), $clientIp, $validateClientIp, $sendReply);

            return;
        }

        // mode === 'remote'
        $exchange = $this->pendingExchange;
        $guessedNodeId = $this->guessedNodeId;
        $this->reset();

        if ($exchange === null) {
            $sendReply(Reply::single(425, 'Use PASV first.'));

            return;
        }

        if ($operation === 'LIST') {
            $this->proceedOrForward($exchange, $operation, $path, $offset, $user->getIdentifier(), $clientIp, $validateClientIp, null, $sendReply);

            return;
        }

        $location = $fileLocator->locate($user, $path);
        $this->rememberLocation($user, $location);

        if (!$location->isLocal() && $location->getNodeId() === $guessedNodeId) {
            $this->proceedOrForward($exchange, $operation, $path, $offset, $user->getIdentifier(), $clientIp, $validateClientIp, null, $sendReply);

            return;
        }

        $targetNodeId = $location->isLocal() ? $this->config->getLocalNode()->getId() : $location->getNodeId();

        $this->logger->info('PASV guessed the wrong node; instructing it to forward the transfer.', [
            'client' => $user->getIdentifier(),
            'operation' => $operation,
            'path' => $path,
            'guessed_node' => $guessedNodeId,
            'target_node' => $targetNodeId,
        ]);

        $this->proceedOrForward($exchange, $operation, $path, $offset, $user->getIdentifier(), $clientIp, $validateClientIp, $targetNodeId, $sendReply);
    }

    public function cancelPending(): void
    {
        $this->reset();
    }

    private function rememberLocation(UserInterface $user, NodeLocationInterface $location): void
    {
        $this->nodePreferenceCache->remember($user->getIdentifier(), $location->isLocal() ? null : $location->getNodeId());
    }

    private function openLocal(string $userIdentifier, string $advertisedHost, bool $secure = false): PromiseInterface
    {
        $this->mode = 'local';

        try {
            $reply = $this->passiveChannelManager->open($advertisedHost, $secure);
        } catch (\Throwable $exception) {
            $this->reset();
            $this->logger->error('Failed to open a local passive data connection.', ['client' => $userIdentifier, 'exception' => $exception]);

            return resolve(Reply::single(425, "Can't open a passive data connection."));
        }

        return resolve($reply);
    }

    private function openRemote(ClusterNode $targetNode, bool $secure): PromiseInterface
    {
        return $this->nodeChannelClient->open($targetNode, $secure)->then(
            function (NodeChannelExchange $exchange): PromiseInterface {
                $this->pendingExchange = $exchange;

                return $exchange->awaitResponse()->then(
                    function (NodeTransferResponse $response): Reply {
                        return Reply::single(227, PasvReplyFormatter::format($response->getHost(), $response->getPort()));
                    },
                    function (\Throwable $exception): Reply {
                        $this->reset();

                        return Reply::single(425, "Can't open a passive data connection.");
                    }
                );
            },
            function (\Throwable $exception): Reply {
                $this->reset();

                return Reply::single(425, "Can't open a passive data connection.");
            }
        );
    }

    private function proceedOrForward(
        NodeChannelExchange $exchange,
        string $operation,
        string $path,
        int $offset,
        string $userIdentifier,
        string $clientIp,
        bool $validateClientIp,
        ?string $targetNodeId,
        callable $sendReply
    ): void {
        $sendReply(Reply::single(150, $this->openingMessageFor($operation)));

        $instruction = new NodeTransferInstruction($operation, $path, $offset, $userIdentifier, $clientIp, $validateClientIp, $targetNodeId);
        $exchange->sendInstruction($instruction);

        $exchange->awaitCompletion()->then(function (bool $success) use ($operation, $sendReply): void {
            $sendReply($this->finalReplyFor($operation, $success));
        });
    }

    private function relay(
        PromiseInterface $localConnection,
        string $targetNodeId,
        string $operation,
        string $path,
        int $offset,
        string $userIdentifier,
        string $clientIp,
        bool $validateClientIp,
        callable $sendReply
    ): void {
        $sendReply(Reply::single(150, $this->openingMessageFor($operation)));

        $this->logger->info('PASV guessed local but the file is on another node; relaying through this node.', [
            'client' => $userIdentifier,
            'operation' => $operation,
            'path' => $path,
            'target_node' => $targetNodeId,
        ]);

        $localConnection->then(
            function (ConnectionInterface $localSide) use ($targetNodeId, $operation, $path, $offset, $userIdentifier, $clientIp, $validateClientIp, $sendReply): void {
                try {
                    $targetNode = $this->config->getNode($targetNodeId);
                } catch (\Throwable $exception) {
                    $localSide->close();
                    $sendReply(Reply::single(451, 'Requested action aborted: local error in processing.'));

                    return;
                }

                $this->nodeChannelClient->open($targetNode)->then(
                    function (NodeChannelExchange $exchange) use ($localSide, $operation, $path, $offset, $userIdentifier, $clientIp, $validateClientIp, $sendReply): void {
                        $exchange->awaitResponse()->then(
                            function (NodeTransferResponse $response) use ($localSide, $sendReply): void {
                                $this->connectAndRelay($localSide, $response, $sendReply);
                            },
                            function (\Throwable $exception) use ($localSide, $sendReply): void {
                                $localSide->close();
                                $sendReply(Reply::single(425, "Can't open data connection."));
                            }
                        );

                        $exchange->sendInstruction(new NodeTransferInstruction($operation, $path, $offset, $userIdentifier, $clientIp, $validateClientIp));
                    },
                    function (\Throwable $exception) use ($localSide, $sendReply): void {
                        $localSide->close();
                        $sendReply(Reply::single(425, "Can't open data connection."));
                    }
                );
            },
            function (\Throwable $exception) use ($sendReply): void {
                $sendReply(Reply::single(425, "Can't open data connection."));
            }
        );
    }

    private function connectAndRelay(ConnectionInterface $localSide, NodeTransferResponse $response, callable $sendReply): void
    {
        $connector = new Connector();

        $connector->connect($response->getHost() . ':' . $response->getPort())->then(
            function (ConnectionInterface $remoteSide) use ($localSide, $sendReply): void {
                NodeRelay::relay($localSide, $remoteSide, function (bool $success) use ($sendReply): void {
                    $sendReply($success
                        ? Reply::single(226, 'Transfer complete.')
                        : Reply::single(426, 'Connection closed; transfer aborted.'));
                });
            },
            function (\Throwable $exception) use ($localSide, $sendReply): void {
                $localSide->close();
                $sendReply(Reply::single(425, "Can't open data connection."));
            }
        );
    }

    private function openingMessageFor(string $operation): string
    {
        if ($operation === 'LIST') {
            return 'Here comes the directory listing.';
        }

        if ($operation === 'RETR') {
            return 'Opening binary mode data connection for file transfer.';
        }

        return 'Ok to send data.';
    }

    private function finalReplyFor(string $operation, bool $success): Reply
    {
        if (!$success) {
            return Reply::single(426, 'Connection closed; transfer aborted.');
        }

        if ($operation === 'LIST') {
            return Reply::single(226, 'Directory send OK.');
        }

        return Reply::single(226, 'Transfer complete.');
    }

    private function reset(): void
    {
        if ($this->mode === 'local') {
            $this->passiveChannelManager->cancelPending();
        }

        $this->mode = null;
        $this->pendingExchange = null;
        $this->guessedNodeId = null;
    }
}
