<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\DirectoryReaderInterface;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\DirectoryListingFormatter;
use enricodias\FtpServer\Protocol\PathResolver;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;
use React\Socket\ConnectionInterface;

final class ListCommandHandler extends AbstractDataCommandHandler
{
    /**
     * @var DirectoryReaderInterface
     */
    private $directoryReader;

    public function __construct(DirectoryReaderInterface $directoryReader)
    {
        $this->directoryReader = $directoryReader;
    }

    public function getVerbs(): array
    {
        return ['LIST'];
    }

    protected function openingMessage(Command $command, Session $session): string
    {
        return 'Here comes the directory listing.';
    }

    protected function transfer(Command $command, Session $session, int $restartOffset, ConnectionInterface $connection, callable $sendReply): void
    {
        $path = PathResolver::resolve($session->getWorkingDirectory(), $command->getArgument());

        try {
            $entries = $this->directoryReader->list($session->getUser(), $path);
            $body = DirectoryListingFormatter::format($entries);
        } catch (\Throwable $exception) {
            $connection->close();
            $sendReply(Reply::single(451, 'Requested action aborted: local error in processing.'));

            return;
        }

        $connection->on('close', function () use ($sendReply): void {
            $sendReply(Reply::single(226, 'Directory send OK.'));
        });

        $connection->end($body);
    }
}
