<?php

namespace enricodias\FtpServer\Node;

use React\Socket\ConnectionInterface;

/**
 * Reads newline-delimited JSON messages from a connection, one object per
 * line. Used for the node coordination channel's wire protocol.
 */
final class JsonLineReader
{
    /**
     * @var string
     */
    private $buffer = '';

    /**
     * @param callable $onMessage function(array $message): void
     * @param callable $onError function(\Throwable $exception): void
     */
    public function __construct(ConnectionInterface $connection, callable $onMessage, callable $onError)
    {
        $connection->on('data', function (string $chunk) use ($onMessage, $onError): void {
            $this->buffer .= $chunk;

            while (($newlinePosition = \strpos($this->buffer, "\n")) !== false) {
                $line = \substr($this->buffer, 0, $newlinePosition);
                $this->buffer = \substr($this->buffer, $newlinePosition + 1);

                $decoded = \json_decode($line, true);

                if (!\is_array($decoded)) {
                    $onError(new \RuntimeException('Received a malformed node channel message.'));
                    continue;
                }

                $onMessage($decoded);
            }
        });
    }
}
