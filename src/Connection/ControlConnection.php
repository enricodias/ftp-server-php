<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\DataCommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use Psr\Log\LoggerInterface;
use React\EventLoop\Loop;
use React\EventLoop\TimerInterface;
use React\Socket\ConnectionInterface;

final class ControlConnection
{
    private const MAX_LINE_LENGTH = 4096;

    /**
     * @var string[]
     */
    private const DATA_VERBS = ['LIST', 'RETR', 'STOR', 'APPE'];

    /**
     * @var ConnectionInterface
     */
    private $connection;

    /**
     * @var CommandProcessor
     */
    private $commandProcessor;

    /**
     * @var array<string, DataCommandHandlerInterface>
     */
    private $dataCommandHandlers;

    /**
     * @var PassiveChannelManager
     */
    private $passiveChannelManager;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var Session
     */
    private $session;

    /**
     * @var int
     */
    private $idleTimeout;

    /**
     * @var TimerInterface|null
     */
    private $idleTimer;

    /**
     * @var string
     */
    private $buffer = '';

    /**
     * @var string
     */
    private $remoteAddress;

    /**
     * @param DataCommandHandlerInterface[] $dataCommandHandlers
     */
    public function __construct(
        ConnectionInterface $connection,
        CommandProcessor $commandProcessor,
        array $dataCommandHandlers,
        PortRange $passivePortRange,
        int $passiveListenerTimeout,
        int $idleTimeout,
        LoggerInterface $logger
    ) {
        $this->connection = $connection;
        $this->commandProcessor = $commandProcessor;
        $this->passiveChannelManager = new PassiveChannelManager($passivePortRange, $passiveListenerTimeout);
        $this->idleTimeout = $idleTimeout;
        $this->logger = $logger;
        $this->remoteAddress = $connection->getRemoteAddress() ?? 'unknown';
        $this->session = new Session();

        $this->dataCommandHandlers = [];

        foreach ($dataCommandHandlers as $handler) {
            foreach ($handler->getVerbs() as $verb) {
                $this->dataCommandHandlers[$verb] = $handler;
            }
        }

        $connection->on('data', function (string $chunk): void {
            $this->onData($chunk);
        });

        $connection->on('close', function (): void {
            $this->cancelIdleTimer();
            $this->passiveChannelManager->cancelPending();
            $this->logger->info('Client disconnected.', ['remote_address' => $this->remoteAddress]);
        });

        $this->logger->info('Client connected.', ['remote_address' => $this->remoteAddress]);

        $this->resetIdleTimer();
        $this->sendReply(Reply::single(220, 'Service ready.'));
    }

    private function onData(string $chunk): void
    {
        $this->resetIdleTimer();
        $this->buffer .= $chunk;

        while (($newlinePosition = \strpos($this->buffer, "\n")) !== false) {
            $line = \substr($this->buffer, 0, $newlinePosition);
            $this->buffer = \substr($this->buffer, $newlinePosition + 1);

            $this->processLine(\rtrim($line, "\r"));
        }

        if (\strlen($this->buffer) > self::MAX_LINE_LENGTH) {
            $this->logger->warning('Command line exceeded maximum length, closing connection.', ['remote_address' => $this->remoteAddress]);
            $this->sendReply(Reply::single(500, 'Command line too long.'));
            $this->close();
        }
    }

    private function processLine(string $line): void
    {
        $command = Command::parse($line);

        if ($command->getVerb() === 'PASV') {
            $this->handlePasv();

            return;
        }

        if (\in_array($command->getVerb(), self::DATA_VERBS, true)) {
            $this->handleDataCommand($command);

            return;
        }

        $this->handleControlCommand($line, $command->getVerb());
    }

    private function handleControlCommand(string $line, string $verb): void
    {
        try {
            $reply = $this->commandProcessor->process($line, $this->session);
        } catch (\Throwable $exception) {
            $this->logger->error('Unhandled exception while processing an FTP command.', [
                'remote_address' => $this->remoteAddress,
                'verb' => $verb,
                'exception' => $exception,
            ]);

            $this->sendReply(Reply::single(451, 'Requested action aborted: local error in processing.'));

            return;
        }

        $this->sendReply($reply);

        if ($reply->shouldCloseConnection()) {
            $this->close();
        }
    }

    private function handlePasv(): void
    {
        if (!$this->requireAuthenticated()) {
            return;
        }

        try {
            $reply = $this->passiveChannelManager->open($this->advertisedHost());
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to open a passive data connection.', [
                'remote_address' => $this->remoteAddress,
                'exception' => $exception,
            ]);

            $this->sendReply(Reply::single(425, "Can't open a passive data connection."));

            return;
        }

        $this->sendReply($reply);
    }

    private function handleDataCommand(Command $command): void
    {
        if (!$this->requireAuthenticated()) {
            return;
        }

        $dataConnection = $this->passiveChannelManager->takePendingConnection();

        if ($dataConnection === null) {
            $this->sendReply(Reply::single(425, 'Use PASV first.'));

            return;
        }

        $restartOffset = $this->session->getRestartOffset();
        $this->session->resetRestartOffset();

        $handler = $this->dataCommandHandlers[$command->getVerb()];
        $handler->handle($command, $this->session, $restartOffset, $dataConnection, function (Reply $reply): void {
            $this->sendReply($reply);
        });
    }

    private function requireAuthenticated(): bool
    {
        if ($this->session->isAuthenticated()) {
            return true;
        }

        $this->sendReply(Reply::single(530, 'Please login with USER and PASS.'));

        return false;
    }

    private function advertisedHost(): string
    {
        $address = $this->connection->getLocalAddress();

        if ($address === null) {
            return '127.0.0.1';
        }

        $withoutScheme = \preg_replace('#^[a-z]+://#', '', $address);
        $lastColon = \strrpos($withoutScheme, ':');

        if ($lastColon === false) {
            return $withoutScheme;
        }

        return \substr($withoutScheme, 0, $lastColon);
    }

    private function sendReply(Reply $reply): void
    {
        $this->connection->write((string) $reply);
    }

    private function close(): void
    {
        $this->cancelIdleTimer();
        $this->passiveChannelManager->cancelPending();
        $this->connection->end();
    }

    private function resetIdleTimer(): void
    {
        $this->cancelIdleTimer();

        $this->idleTimer = Loop::get()->addTimer($this->idleTimeout, function (): void {
            $this->logger->info('Client idle timeout reached, closing connection.', ['remote_address' => $this->remoteAddress]);
            $this->sendReply(Reply::single(421, 'Timeout: closing control connection.'));
            $this->close();
        });
    }

    private function cancelIdleTimer(): void
    {
        if ($this->idleTimer !== null) {
            Loop::get()->cancelTimer($this->idleTimer);
            $this->idleTimer = null;
        }
    }
}