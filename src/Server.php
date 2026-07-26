<?php

namespace enricodias\FtpServer;

use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Connection\ControlConnection;
use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Contract\FileReaderInterface;
use enricodias\FtpServer\Contract\FileWriterInterface;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\DataCommandHandlerInterface;
use enricodias\FtpServer\Protocol\Handler\CdupCommandHandler;
use enricodias\FtpServer\Protocol\Handler\CwdCommandHandler;
use enricodias\FtpServer\Protocol\Handler\DeleCommandHandler;
use enricodias\FtpServer\Protocol\Handler\FeatCommandHandler;
use enricodias\FtpServer\Protocol\Handler\ListCommandHandler;
use enricodias\FtpServer\Protocol\Handler\MkdCommandHandler;
use enricodias\FtpServer\Protocol\Handler\NoopCommandHandler;
use enricodias\FtpServer\Protocol\Handler\PassCommandHandler;
use enricodias\FtpServer\Protocol\Handler\PwdCommandHandler;
use enricodias\FtpServer\Protocol\Handler\QuitCommandHandler;
use enricodias\FtpServer\Protocol\Handler\RestCommandHandler;
use enricodias\FtpServer\Protocol\Handler\RetrCommandHandler;
use enricodias\FtpServer\Protocol\Handler\RmdCommandHandler;
use enricodias\FtpServer\Protocol\Handler\RnfrCommandHandler;
use enricodias\FtpServer\Protocol\Handler\RntoCommandHandler;
use enricodias\FtpServer\Protocol\Handler\StorCommandHandler;
use enricodias\FtpServer\Protocol\Handler\SystCommandHandler;
use enricodias\FtpServer\Protocol\Handler\TypeCommandHandler;
use enricodias\FtpServer\Protocol\Handler\UserCommandHandler;
use enricodias\FtpServer\Node\NodeChannelServer;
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

    public function __construct(
        Config $config,
        AuthenticatorInterface $authenticator,
        DirectoryReaderInterface $directoryReader,
        FileReaderInterface $fileReader,
        FileWriterInterface $fileWriter,
        ?LoggerInterface $logger = null
    ) {
        $this->config = $config;
        $this->logger = $logger ?? new NullLogger();

        if ($config->isClusteringEnabled()) {
            $this->nodeChannelServer = new NodeChannelServer($config, $fileReader, $fileWriter, $this->logger);
        }
        $this->commandProcessor = new CommandProcessor([
            new UserCommandHandler(),
            new PassCommandHandler($authenticator),
            new QuitCommandHandler(),
            new NoopCommandHandler(),
            new PwdCommandHandler(),
            new CwdCommandHandler($directoryReader),
            new CdupCommandHandler($directoryReader),
            new MkdCommandHandler($directoryReader),
            new RmdCommandHandler($directoryReader),
            new DeleCommandHandler($fileWriter),
            new RnfrCommandHandler($directoryReader),
            new RntoCommandHandler($directoryReader),
            new TypeCommandHandler(),
            new SystCommandHandler(),
            new FeatCommandHandler(),
            new RestCommandHandler(),
        ]);
        $this->dataCommandHandlers = [
            new ListCommandHandler($directoryReader),
            new RetrCommandHandler($fileReader),
            new StorCommandHandler($fileWriter),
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
            new ControlConnection(
                $connection,
                $this->commandProcessor,
                $this->dataCommandHandlers,
                $this->config->getPassivePortRange(),
                $this->config->getPassiveListenerTimeout(),
                $this->config->getControlIdleTimeout(),
                $this->logger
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