<?php

namespace enricodias\FtpServer;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Connection\ControlConnection;
use enricodias\FtpServer\Connection\PassiveChannelManager;
use enricodias\FtpServer\Connection\PassiveRouter;
use enricodias\FtpServer\Connection\TlsUpgrader;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileLocatorInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Exception\InvalidConfigException;
use enricodias\FtpServer\Node\NodeChannelClient;
use enricodias\FtpServer\Node\NodeChannelServer;
use enricodias\FtpServer\Node\NodePreferenceCache;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\DataCommandHandlerInterface;
use enricodias\FtpServer\Protocol\Handler as Handler;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\TcpServer;

final class Server
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var CommandProcessor
     */
    private $commandProcessor;

    /**
     * @var DataCommandHandlerInterface[]
     */
    private $dataCommandHandlers;

    /**
     * @var FileLocatorInterface|null
     */
    private $fileLocator;

    /**
     * @var NodeChannelClient|null
     */
    private $nodeChannelClient;

    /**
     * @var NodePreferenceCache
     */
    private $nodePreferenceCache;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var TcpServer|null
     */
    private $tcpServer;

    /**
     * @var NodeChannelServer|null
     */
    private $nodeChannelServer;

    /**
     * @var TlsUpgrader|null
     */
    private $tlsUpgrader;

    public function __construct(
        Config $config,
        AuthenticatorInterface $authenticator,
        DirectoryReaderInterface $directoryReader,
        FileReaderInterface $fileReader,
        FileWriterInterface $fileWriter,
        ?FileLocatorInterface $fileLocator = null,
        ?LoggerInterface $logger = null
    ) {
        if ($config->isClusteringEnabled() && $fileLocator === null) {
            throw new InvalidConfigException('A FileLocatorInterface is required when clustering is enabled.');
        }

        $this->config = $config;
        $this->fileLocator = $fileLocator;
        $this->logger = $logger ?? new NullLogger();
        $this->nodePreferenceCache = new NodePreferenceCache();

        if ($config->isFtpsEnabled()) {
            $this->tlsUpgrader = new TlsUpgrader($config->getTls());
        }

        if ($config->isClusteringEnabled()) {
            $this->nodeChannelClient = new NodeChannelClient($config);
            $this->nodeChannelServer = new NodeChannelServer(
                $config,
                $directoryReader,
                $fileReader,
                $fileWriter,
                $this->nodeChannelClient,
                $this->logger
            );
        }

        $this->commandProcessor = new CommandProcessor([
            new Handler\UserCommandHandler(),
            new Handler\PassCommandHandler($authenticator, $this->nodePreferenceCache),
            new Handler\QuitCommandHandler(),
            new Handler\NoopCommandHandler(),
            new Handler\PwdCommandHandler(),
            new Handler\CwdCommandHandler($directoryReader),
            new Handler\CdupCommandHandler($directoryReader),
            new Handler\MkdCommandHandler($directoryReader),
            new Handler\RmdCommandHandler($directoryReader),
            new Handler\DeleCommandHandler($fileWriter),
            new Handler\RnfrCommandHandler($directoryReader),
            new Handler\RntoCommandHandler($directoryReader),
            new Handler\TypeCommandHandler(),
            new Handler\SystCommandHandler(),
            new Handler\FeatCommandHandler($config->isFtpsEnabled()),
            new Handler\RestCommandHandler(),
            new Handler\AuthCommandHandler($config->isFtpsEnabled()),
            new Handler\PbszCommandHandler($config->isFtpsEnabled()),
            new Handler\ProtCommandHandler($config->isFtpsEnabled()),
        ]);
        $this->dataCommandHandlers = [
            new Handler\ListCommandHandler($directoryReader),
            new Handler\RetrCommandHandler($fileReader),
            new Handler\StorCommandHandler($fileWriter),
        ];
    }

    public function listen(): void
    {
        if ($this->tcpServer !== null) {
            return;
        }

        try {
            $this->tcpServer = new TcpServer('0.0.0.0:' . $this->config->getMainPort());
        } catch (\Throwable $exception) {
            $this->logger->critical('Failed to start FTP server.', [
                'port' => $this->config->getMainPort(),
                'exception' => $exception,
            ]);

            throw $exception;
        }

        $this->logger->info('FTP server listening.', [
            'port' => $this->config->getMainPort(),
            'passive_port_range' => [
                $this->config->getPassivePortRange()->getMin(),
                $this->config->getPassivePortRange()->getMax(),
            ],
            'ftps_enabled' => $this->config->isFtpsEnabled(),
            'clustering_enabled' => $this->config->isClusteringEnabled(),
        ]);

        $this->tcpServer->on('connection', function (ConnectionInterface $connection): void {
            $passiveRouter = null;

            if ($this->config->isClusteringEnabled()) {
                $passiveRouter = new PassiveRouter(
                    $this->config,
                    new PassiveChannelManager($this->config->getPassivePortRange(), $this->config->getPassiveListenerTimeout(), $this->config->getTls()),
                    $this->nodeChannelClient,
                    $this->nodePreferenceCache,
                    $this->fileLocator,
                    $this->logger
                );
            }

            new ControlConnection(
                $connection,
                $this->commandProcessor,
                $this->dataCommandHandlers,
                $this->config->getPassivePortRange(),
                $this->config->getPassiveListenerTimeout(),
                $this->config->getControlIdleTimeout(),
                $this->logger,
                $passiveRouter,
                $this->tlsUpgrader,
                $this->config->getTls()
            );
        });

        if ($this->nodeChannelServer !== null) {
            $this->nodeChannelServer->listen();
        }
    }

    public function run(): void
    {
        $this->listen();

        Loop::get()->run();
    }

    public function stop(): void
    {
        if ($this->tcpServer !== null) {
            $this->tcpServer->close();
            $this->tcpServer = null;
            $this->logger->info('FTP server stopped.');
        }

        if ($this->nodeChannelServer !== null) {
            $this->nodeChannelServer->stop();
        }
    }
}