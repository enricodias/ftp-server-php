<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandProcessor;
use enricodias\FtpServer\Protocol\DataCommandHandlerInterface;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use Psr\Log\LoggerInterface;
use React\EventLoop\Loop;
use React\EventLoop\TimerInterface;
use React\Promise\PromiseInterface;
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
     * @var PassiveRouter|null
     */
    private $passiveRouter;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var TlsUpgrader|null
     */
    private $tlsUpgrader;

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
        LoggerInterface $logger,
        ?PassiveRouter $passiveRouter = null,
        ?TlsUpgrader $tlsUpgrader = null,
        ?TlsCertificate $tls = null
    ) {
        $this->connection = $connection;
        $this->commandProcessor = $commandProcessor;
        $this->passiveChannelManager = new PassiveChannelManager($passivePortRange, $passiveListenerTimeout, $tls);
        $this->passiveRouter = $passiveRouter;
        $this->idleTimeout = $idleTimeout;
        $this->logger = $logger;
        $this->tlsUpgrader = $tlsUpgrader;
        $this->remoteAddress = $connection->getRemoteAddress() ?? 'unknown';
        $this->session = new Session();

        TlsGracefulShutdown::arm($connection);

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

            if ($this->passiveRouter !== null) {
                $this->passiveRouter->cancelPending();
            }

            $this->logger->info('Client disconnected.', $this->context());
        });

        $this->logger->info('Client connected.', $this->context());

        $this->resetIdleTimer();
        $this->sendReply(Reply::single(220, 'Service ready.'));
    }

    private function clientIdentifier(): string
    {
        if (!$this->session->isAuthenticated()) {
            return 'unauthenticated';
        }

        return $this->session->getUser()->getIdentifier();
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function context(array $extra = []): array
    {
        return ['remote_address' => $this->remoteAddress, 'client' => $this->clientIdentifier()] + $extra;
    }

    private function logCommand(Command $command): void
    {
        $context = ['verb' => $command->getVerb()];

        // PASS's argument is a password; every other command's argument
        // (a path, a username, a transfer type, etc) is safe to log.
        if ($command->getVerb() !== 'PASS' && $command->hasArgument()) {
            $context['argument'] = $command->getArgument();
        }

        $this->logger->info('Command received.', $this->context($context));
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
            $this->logger->warning('Command line exceeded maximum length, closing connection.', $this->context());
            $this->sendReply(Reply::single(500, 'Command line too long.'));
            $this->close();
        }
    }

    private function processLine(string $line): void
    {
        $command = Command::parse($line);

        $this->logCommand($command);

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
            $this->logger->error('Unhandled exception while processing an FTP command.', $this->context([
                'verb' => $verb,
                'exception' => $exception,
            ]));

            $this->sendReply(Reply::single(451, 'Requested action aborted: local error in processing.'));

            return;
        }

        $this->sendReply($reply);

        if ($reply->shouldCloseConnection()) {
            $this->close();

            return;
        }

        if ($reply->shouldStartTls()) {
            $this->startTls();
        }
    }

    private function startTls(): void
    {
        if ($this->tlsUpgrader === null) {
            $this->logger->error('AUTH TLS accepted without a TLS upgrader configured, closing connection.', $this->context());
            $this->close();

            return;
        }

        $this->tlsUpgrader->upgrade($this->connection)->then(function (): void {
            $this->session->markSecure();
            $this->logger->info('Control connection upgraded to TLS.', $this->context());
        }, function (\Throwable $exception): void {
            $this->logger->error('TLS handshake failed on the control connection, closing it.', $this->context([
                'exception' => $exception,
            ]));

            $this->close();
        });
    }

    private function handlePasv(): void
    {
        if (!$this->requireAuthenticated()) {
            return;
        }

        $advertisedHost = AddressHelper::extractHost($this->connection->getLocalAddress());
        $secure = $this->session->getDataProtectionLevel() === Session::PROTECTION_PRIVATE;

        if ($this->passiveRouter === null) {
            $this->handleLocalPasv($advertisedHost, $secure);

            return;
        }

        $this->passiveRouter->openPassive($this->session->getUser()->getIdentifier(), $advertisedHost, $secure)->then(function (Reply $reply): void {
            $this->sendReply($reply);
        });
    }

    private function handleLocalPasv(string $advertisedHost, bool $secure): void
    {
        try {
            $reply = $this->passiveChannelManager->open($advertisedHost, $secure);
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to open a passive data connection.', $this->context([
                'exception' => $exception,
            ]));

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

        if ($this->passiveRouter === null) {
            $this->handleLocalDataCommand($command);

            return;
        }

        $operation = $command->getVerb();

        if ($operation !== 'LIST' && !$command->hasArgument()) {
            $this->sendReply(Reply::single(501, 'Missing file name.'));

            return;
        }

        $restartOffset = $this->session->getRestartOffset();
        $this->session->resetRestartOffset();

        $path = PathResolver::resolve($this->session->getWorkingDirectory(), $command->getArgument());
        $clientIp = AddressHelper::extractHost($this->connection->getRemoteAddress());
        $user = $this->session->getUser();

        $this->passiveRouter->resolveDataCommand(
            $user,
            $operation,
            $path,
            $restartOffset,
            $clientIp,
            $this->session->shouldValidateClientIp(),
            function (PromiseInterface $localDataConnection) use ($command, $restartOffset): void {
                $handler = $this->dataCommandHandlers[$command->getVerb()];
                $handler->handle($command, $this->session, $restartOffset, $localDataConnection, function (Reply $reply): void {
                    $this->sendReply($reply);
                });
            },
            function (Reply $reply): void {
                $this->sendReply($reply);
            }
        );
    }

    private function handleLocalDataCommand(Command $command): void
    {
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

    private function sendReply(Reply $reply): void
    {
        $this->connection->write((string) $reply);
    }

    private function close(): void
    {
        $this->cancelIdleTimer();
        $this->passiveChannelManager->cancelPending();

        if ($this->passiveRouter !== null) {
            $this->passiveRouter->cancelPending();
        }

        $this->connection->end();
    }

    private function resetIdleTimer(): void
    {
        $this->cancelIdleTimer();

        $this->idleTimer = Loop::get()->addTimer($this->idleTimeout, function (): void {
            $this->logger->info('Client idle timeout reached, closing connection.', $this->context());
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