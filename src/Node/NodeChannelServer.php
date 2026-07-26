<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Connection\AddressHelper;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use Psr\Log\LoggerInterface;
use React\Socket\ConnectionInterface;
use React\Socket\SecureServer;
use React\Socket\TcpServer;

/**
 * The storage-node side of the node coordination channel: a TLS listener
 * on Config::getNodeChannelPort(), reachable only from IPs present in the
 * configured cluster node list (defense in depth alongside the shared
 * secret checked per-connection by NodeChannelConnection).
 */
final class NodeChannelServer
{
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
     * @var SecureServer|null
     */
    private $tcpServer;

    public function __construct(Config $config, FileReaderInterface $fileReader, FileWriterInterface $fileWriter, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->fileReader = $fileReader;
        $this->fileWriter = $fileWriter;
        $this->logger = $logger;
    }

    public function listen(): void
    {
        if ($this->tcpServer !== null) {
            return;
        }

        $tls = $this->config->getTls();

        $tlsContext = [
            'local_cert' => $tls->getCertificatePath(),
            'local_pk' => $tls->getPrivateKeyPath(),
        ];

        try {
            $tcp = new TcpServer('0.0.0.0:' . $this->config->getNodeChannelPort());
            $this->tcpServer = new SecureServer($tcp, null, $tlsContext);
        } catch (\Throwable $exception) {
            $this->logger->critical('Failed to start the node coordination channel.', [
                'port' => $this->config->getNodeChannelPort(),
                'exception' => $exception,
            ]);

            throw $exception;
        }

        $this->logger->info('Node coordination channel listening.', ['port' => $this->config->getNodeChannelPort()]);

        $this->tcpServer->on('connection', function (ConnectionInterface $connection): void {
            $this->handleConnection($connection);
        });
    }

    public function stop(): void
    {
        if ($this->tcpServer !== null) {
            $this->tcpServer->close();
            $this->tcpServer = null;
            $this->logger->info('Node coordination channel stopped.');
        }
    }

    private function handleConnection(ConnectionInterface $connection): void
    {
        $remoteHost = AddressHelper::extractHost($connection->getRemoteAddress());

        if (!$this->isAllowedHost($remoteHost)) {
            $this->logger->warning('Rejected a node channel connection from a disallowed IP.', ['remote_address' => $remoteHost]);
            $connection->close();

            return;
        }

        new NodeChannelConnection($connection, $this->config, $this->fileReader, $this->fileWriter, $this->logger);
    }

    private function isAllowedHost(string $host): bool
    {
        foreach ($this->config->getNodes() as $node) {
            if ($node->getIp() === $host) {
                return true;
            }
        }

        return false;
    }
}
