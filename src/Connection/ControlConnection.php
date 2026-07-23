<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandProcessor;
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
     * @var ConnectionInterface
     */
    private $connection;

    /**
     * @var CommandProcessor
     */
    private $commandProcessor;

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

    public function __construct(ConnectionInterface $connection, CommandProcessor $commandProcessor, int $idleTimeout, LoggerInterface $logger)
    {
        $this->connection = $connection;
        $this->commandProcessor = $commandProcessor;
        $this->session = new Session();
        $this->idleTimeout = $idleTimeout;
        $this->logger = $logger;
        $this->remoteAddress = $connection->getRemoteAddress() ?? 'unknown';

        $connection->on('data', function (string $chunk): void {
            $this->onData($chunk);
        });

        $connection->on('close', function (): void {
            $this->cancelIdleTimer();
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
        $verb = Command::parse($line)->getVerb();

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

    private function sendReply(Reply $reply): void
    {
        $this->connection->write((string) $reply);
    }

    private function close(): void
    {
        $this->cancelIdleTimer();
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