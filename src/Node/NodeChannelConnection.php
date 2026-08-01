<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Connection\AddressHelper;
use enricodias\FtpServer\Connection\PassiveListener;
use enricodias\FtpServer\Connection\PassivePortBinder;
use enricodias\FtpServer\Connection\TlsGracefulShutdown;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\InvalidConfigException;
use enricodias\FtpServer\Exception\InvalidNodeMessageException;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\DirectoryListingFormatter;
use enricodias\FtpServer\Protocol\FileStreamTransfer;
use Psr\Log\LoggerInterface;
use React\EventLoop\Loop;
use React\Socket\Connector;
use React\Socket\ConnectionInterface;
use React\Socket\SecureServer;

/**
 * Handles a single inbound node channel connection on the receiving side.
 * Every node runs one of these per incoming connection, regardless of
 * whether the caller is the original control node or another node acting
 * as a relay-initiator (Case 4 below) the protocol is the same either way.
 *
 * Flow: verify the shared secret -> open a passive listener and report it
 * back ("opened") -> wait for both an FTP client to connect to that
 * listener AND a "proceed" or "forward" instruction to arrive (in either
 * order) -> either serve the transfer directly ("proceed": RETR/STOR/APPE
 * against local storage, or LIST against the local DirectoryReaderInterface,
 * included because a speculative guess commits to a node before knowing
 * whether the next command is even a file transfer) or relay it to the
 * real owner ("forward", via this node's own NodeChannelClient, the
 * target may legitimately be the node that sent the forward instruction in
 * the first place, when the guess was wrong and the file is actually
 * local to it; that is not a special case) -> report completion and
 * close.
 */
final class NodeChannelConnection
{
    /**
     * @var ConnectionInterface
     */
    private $connection;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var DirectoryReaderInterface
     */
    private $directoryReader;

    /**
     * @var FileReaderInterface
     */
    private $fileReader;

    /**
     * @var FileWriterInterface
     */
    private $fileWriter;

    /**
     * @var NodeChannelClient
     */
    private $nodeChannelClient;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var bool
     */
    private $secretVerified = false;

    /**
     * @var PassiveListener|null
     */
    private $listener;

    /**
     * @var ConnectionInterface|null
     */
    private $dataConnection;

    /**
     * @var NodeTransferInstruction|null
     */
    private $instruction;

    /**
     * @var bool
     */
    private $finished = false;

    public function __construct(
        ConnectionInterface $connection,
        Config $config,
        DirectoryReaderInterface $directoryReader,
        FileReaderInterface $fileReader,
        FileWriterInterface $fileWriter,
        NodeChannelClient $nodeChannelClient,
        LoggerInterface $logger
    ) {
        $this->connection = $connection;
        $this->config = $config;
        $this->directoryReader = $directoryReader;
        $this->fileReader = $fileReader;
        $this->fileWriter = $fileWriter;
        $this->nodeChannelClient = $nodeChannelClient;
        $this->logger = $logger;

        TlsGracefulShutdown::arm($connection);

        new JsonLineReader(
            $connection,
            function (array $message): void {
                $this->handleMessage($message);
            },
            function (\Throwable $exception): void {
                $this->logger->warning('Received a malformed node channel message.', ['exception' => $exception]);
                $this->connection->close();
            }
        );

        $connection->on('close', function (): void {
            if ($this->listener !== null) {
                $this->listener->cancel();
            }

            $this->finished = true;
        });
    }

    private function handleMessage(array $message): void
    {
        $type = \array_key_exists('type', $message) ? $message['type'] : null;

        if (!$this->secretVerified) {
            $this->handleOpen($message, $type);

            return;
        }

        if ($type === 'proceed' || $type === 'forward') {
            $this->handleInstruction($message);
        }
    }

    private function handleOpen(array $message, ?string $type): void
    {
        if ($type !== 'open') {
            $this->connection->close();

            return;
        }

        if (!\array_key_exists('secret', $message) || !\hash_equals((string) $this->config->getSharedSecret(), (string) $message['secret'])) {
            // No response sent for an auth failure: fail closed, avoid
            // giving a potential attacker any signal about why it failed.
            $this->logger->warning('Rejected a node channel request: invalid shared secret.', [
                'remote_address' => $this->connection->getRemoteAddress(),
            ]);
            $this->connection->close();

            return;
        }

        $this->secretVerified = true;
        $secure = \array_key_exists('secure', $message) && $message['secure'] === true;
        $this->openPassiveListener($secure);
    }

    /**
     * @param bool $secure Whether the FTP client will connect to this
     *                      listener directly with PROT P active. The
     *                      listener is then TLS-from-accept, the same as
     *                      any other PROT P data connection; there is no
     *                      relay-node distinction here, since this method
     *                      only ever serves a directly client-facing
     *                      listener (a forwarding node's own onward
     *                      connection to another node is a separate,
     *                      internal Connector call, not this listener).
     */
    private function openPassiveListener(bool $secure): void
    {
        try {
            $tcpServer = PassivePortBinder::bind($this->config->getPassivePortRange());

            if ($secure) {
                $tcpServer = new SecureServer($tcpServer, Loop::get(), $this->config->getTls()->toStreamContext());
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to open a brokered passive data connection.', ['exception' => $exception]);
            $this->sendMessage(['type' => 'error', 'error' => "Can't open a passive data connection."]);
            $this->connection->end();

            return;
        }

        $this->listener = new PassiveListener($tcpServer, $this->config->getPassiveListenerTimeout());
        $host = AddressHelper::extractHost($this->connection->getLocalAddress());
        $expiresAt = \time() + $this->config->getPassiveListenerTimeout();
        $response = new NodeTransferResponse($host, $this->listener->getPort(), $expiresAt);

        $this->sendMessage(['type' => 'opened'] + $response->toArray());

        $this->listener->promise()->then(
            function (ConnectionInterface $dataConnection): void {
                $this->dataConnection = $dataConnection;
                $this->maybeProceed();
            },
            function (\Throwable $exception): void {
                $this->finish(false);
            }
        );
    }

    private function handleInstruction(array $message): void
    {
        try {
            $instruction = NodeTransferInstruction::fromArray($message);
        } catch (InvalidNodeMessageException $exception) {
            $this->finish(false);

            return;
        }

        $this->instruction = $instruction;
        $this->maybeProceed();
    }

    private function maybeProceed(): void
    {
        if ($this->dataConnection === null || $this->instruction === null) {
            // Still waiting on whichever of "client connected" / "instruction
            // received" has not happened yet.
            return;
        }

        $instruction = $this->instruction;

        if ($instruction->shouldValidateClientIp()) {
            $actualIp = AddressHelper::extractHost($this->dataConnection->getRemoteAddress());

            if ($actualIp !== $instruction->getClientIp()) {
                $this->logger->warning('Rejected a brokered data connection: client IP mismatch.', [
                    'client' => $instruction->getUserIdentifier(),
                    'expected' => $instruction->getClientIp(),
                    'actual' => $actualIp,
                ]);
                $this->dataConnection->close();
                $this->finish(false);

                return;
            }
        }

        if ($instruction->isForward()) {
            $this->forward($instruction);

            return;
        }

        $this->serveLocally($instruction);
    }

    private function serveLocally(NodeTransferInstruction $instruction): void
    {
        if ($instruction->getOperation() === 'LIST') {
            $this->serveList($instruction);

            return;
        }

        $user = new RemoteUser($instruction->getUserIdentifier());
        $onComplete = function (bool $success): void {
            $this->finish($success);
        };
        $onStorageError = function (StorageOperationException $exception): void {
            $this->finish(false);
        };

        if ($instruction->getOperation() === 'RETR') {
            FileStreamTransfer::retrieve($this->fileReader, $user, $instruction->getPath(), $instruction->getOffset(), $this->dataConnection, $onComplete, $onStorageError);

            return;
        }

        FileStreamTransfer::store($this->fileWriter, $user, $instruction->getPath(), $instruction->getOperation() === 'APPE', $this->dataConnection, $onComplete, $onStorageError);
    }

    private function serveList(NodeTransferInstruction $instruction): void
    {
        $user = new RemoteUser($instruction->getUserIdentifier());
        $dataConnection = $this->dataConnection;

        try {
            $entries = $this->directoryReader->list($user, $instruction->getPath());
            $body = DirectoryListingFormatter::format($entries);
        } catch (\Throwable $exception) {
            $dataConnection->close();
            $this->finish(false);

            return;
        }

        $dataConnection->on('close', function (): void {
            $this->finish(true);
        });

        $dataConnection->end($body);
    }

    private function forward(NodeTransferInstruction $instruction): void
    {
        try {
            $targetNode = $this->config->getNode($instruction->getTargetNodeId());
        } catch (InvalidConfigException $exception) {
            $this->dataConnection->close();
            $this->finish(false);

            return;
        }

        $this->logger->info('Guessed wrong: forwarding a brokered data connection to the node that actually owns the file.', [
            'client' => $instruction->getUserIdentifier(),
            'operation' => $instruction->getOperation(),
            'path' => $instruction->getPath(),
            'target_node' => $instruction->getTargetNodeId(),
        ]);

        $onwardInstruction = $instruction->withoutForwarding();

        $this->nodeChannelClient->open($targetNode)->then(
            function (NodeChannelExchange $exchange) use ($onwardInstruction): void {
                $exchange->awaitResponse()->then(
                    function (NodeTransferResponse $response): void {
                        $this->connectAndRelay($response);
                    },
                    function (\Throwable $exception): void {
                        $this->dataConnection->close();
                        $this->finish(false);
                    }
                );

                $exchange->sendInstruction($onwardInstruction);
            },
            function (\Throwable $exception): void {
                $this->dataConnection->close();
                $this->finish(false);
            }
        );
    }

    private function connectAndRelay(NodeTransferResponse $response): void
    {
        $connector = new Connector();

        $connector->connect($response->getHost() . ':' . $response->getPort())->then(
            function (ConnectionInterface $remoteSide): void {
                NodeRelay::relay($this->dataConnection, $remoteSide, function (bool $success): void {
                    $this->finish($success);
                });
            },
            function (\Throwable $exception): void {
                $this->dataConnection->close();
                $this->finish(false);
            }
        );
    }

    private function finish(bool $success): void
    {
        if ($this->finished) {
            return;
        }

        $this->finished = true;
        $this->sendMessage(['type' => 'complete', 'success' => $success]);
        $this->connection->end();
    }

    private function sendMessage(array $payload): void
    {
        $this->connection->write(\json_encode($payload) . "\n");
    }
}