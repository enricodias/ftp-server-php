<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Connection\AddressHelper;
use enricodias\FtpServer\Connection\PassiveListener;
use enricodias\FtpServer\Connection\PassivePortBinder;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\InvalidNodeMessageException;
use enricodias\FtpServer\Exception\StorageOperationException;
use enricodias\FtpServer\Protocol\FileStreamTransfer;
use Psr\Log\LoggerInterface;
use React\Socket\ConnectionInterface;

/**
 * Handles a single inbound node channel connection on the storage-node
 * side: verifies the shared secret, opens a passive listener for the
 * requested transfer, reports it back, then performs the transfer itself
 * once the FTP client connects, and finally reports completion, all over
 * the same connection.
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
     * @var FileReaderInterface
     */
    private $fileReader;

    /**
     * @var FileWriterInterface
     */
    private $fileWriter;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var bool
     */
    private $requestHandled = false;

    public function __construct(
        ConnectionInterface $connection,
        Config $config,
        FileReaderInterface $fileReader,
        FileWriterInterface $fileWriter,
        LoggerInterface $logger
    ) {
        $this->connection = $connection;
        $this->config = $config;
        $this->fileReader = $fileReader;
        $this->fileWriter = $fileWriter;
        $this->logger = $logger;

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
    }

    private function handleMessage(array $message): void
    {
        // Only the first message on a connection is a request; anything
        // arriving after that is unexpected on this side of the channel.
        if ($this->requestHandled) {
            return;
        }

        $this->requestHandled = true;

        if (!\array_key_exists('secret', $message) || !\hash_equals((string) $this->config->getSharedSecret(), (string) $message['secret'])) {
            // No response sent for an auth failure: fail closed, avoid
            // giving a potential attacker any signal about why it failed.
            $this->logger->warning('Rejected a node channel request: invalid shared secret.', [
                'remote_address' => $this->connection->getRemoteAddress(),
            ]);
            $this->connection->close();

            return;
        }

        try {
            $request = NodeTransferRequest::fromArray($message);
        } catch (InvalidNodeMessageException $exception) {
            $this->sendError($exception->getMessage());

            return;
        }

        $this->openPassiveListenerFor($request);
    }

    private function openPassiveListenerFor(NodeTransferRequest $request): void
    {
        try {
            $tcpServer = PassivePortBinder::bind($this->config->getPassivePortRange());
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to open a brokered passive data connection.', ['exception' => $exception]);
            $this->sendError("Can't open a passive data connection.");

            return;
        }

        $listener = new PassiveListener($tcpServer, $this->config->getPassiveListenerTimeout());
        $host = AddressHelper::extractHost($this->connection->getLocalAddress());
        $expiresAt = \time() + $this->config->getPassiveListenerTimeout();

        $response = new NodeTransferResponse($host, $listener->getPort(), $expiresAt);
        $this->connection->write(\json_encode($response->toArray()) . "\n");

        $listener->promise()->then(
            function (ConnectionInterface $dataConnection) use ($request): void {
                $this->handleDataConnection($request, $dataConnection);
            },
            function (\Throwable $exception): void {
                $this->sendCompletion(false);
            }
        );
    }

    private function handleDataConnection(NodeTransferRequest $request, ConnectionInterface $dataConnection): void
    {
        if ($request->shouldValidateClientIp()) {
            $actualIp = AddressHelper::extractHost($dataConnection->getRemoteAddress());

            if ($actualIp !== $request->getClientIp()) {
                $this->logger->warning('Rejected a brokered data connection: client IP mismatch.', [
                    'expected' => $request->getClientIp(),
                    'actual' => $actualIp,
                ]);
                $dataConnection->close();
                $this->sendCompletion(false);

                return;
            }
        }

        $user = new RemoteUser($request->getUserIdentifier());
        $onComplete = function (bool $success): void {
            $this->sendCompletion($success);
        };
        $onStorageError = function (StorageOperationException $exception): void {
            $this->sendCompletion(false);
        };

        if ($request->getOperation() === 'RETR') {
            FileStreamTransfer::retrieve($this->fileReader, $user, $request->getPath(), $request->getOffset(), $dataConnection, $onComplete, $onStorageError);

            return;
        }

        FileStreamTransfer::store($this->fileWriter, $user, $request->getPath(), $request->getOperation() === 'APPE', $dataConnection, $onComplete, $onStorageError);
    }

    private function sendCompletion(bool $success): void
    {
        $this->connection->write(\json_encode(['status' => $success ? 'complete' : 'failed']) . "\n");
        $this->connection->end();
    }

    private function sendError(string $message): void
    {
        $this->connection->write(\json_encode(['error' => $message]) . "\n");
        $this->connection->end();
    }
}
