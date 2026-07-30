<?php

namespace enricodias\FtpServer\Node;

use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\ConnectionInterface;

/**
 * Wraps one node channel connection from the calling side: sends the
 * "proceed"/"forward" instruction once it is known (which may be well
 * after the connection was opened, for a speculative guess), and exposes
 * the "opened" response and the later "complete" signal as separate
 * promises, since all three are messages on the same long-lived
 * connection rather than a single request/response.
 */
final class NodeChannelExchange
{
    /**
     * @var ConnectionInterface
     */
    private $connection;

    /**
     * @var Deferred
     */
    private $responseDeferred;

    /**
     * @var Deferred
     */
    private $completionDeferred;

    /**
     * @var bool
     */
    private $responseSettled = false;

    /**
     * @var bool
     */
    private $completionSettled = false;

    public function __construct(ConnectionInterface $connection)
    {
        $this->connection = $connection;
        $this->responseDeferred = new Deferred();
        $this->completionDeferred = new Deferred();

        new JsonLineReader(
            $connection,
            function (array $message): void {
                $this->onMessage($message);
            },
            function (\Throwable $exception): void {
                $this->onError($exception);
            }
        );

        $connection->on('close', function (): void {
            if (!$this->responseSettled) {
                $this->settleResponseWithError(new \RuntimeException('Connection closed before a response was received.'));
            }

            $this->settleCompletion(false);
        });
    }

    public function sendInstruction(NodeTransferInstruction $instruction): void
    {
        $this->connection->write(\json_encode($instruction->toArray()) . "\n");
    }

    public function awaitResponse(): PromiseInterface
    {
        return $this->responseDeferred->promise();
    }

    public function awaitCompletion(): PromiseInterface
    {
        return $this->completionDeferred->promise();
    }

    private function onMessage(array $message): void
    {
        $type = \array_key_exists('type', $message) ? $message['type'] : null;

        if ($type === 'opened') {
            try {
                $response = NodeTransferResponse::fromArray($message);
            } catch (\Throwable $exception) {
                $this->settleResponseWithError($exception);

                return;
            }

            $this->responseSettled = true;
            $this->responseDeferred->resolve($response);

            return;
        }

        if ($type === 'error') {
            $reason = \array_key_exists('error', $message) ? (string) $message['error'] : 'Unknown node channel error.';
            $this->settleResponseWithError(new \RuntimeException($reason));
            $this->settleCompletion(false);

            return;
        }

        if ($type === 'complete') {
            $success = \array_key_exists('success', $message) && $message['success'] === true;
            $this->settleCompletion($success);

            return;
        }

        // Unrecognized message type: ignore rather than fail the whole
        // exchange, in case of future protocol additions.
    }

    private function onError(\Throwable $exception): void
    {
        if (!$this->responseSettled) {
            $this->settleResponseWithError($exception);
        }

        $this->settleCompletion(false);
    }

    private function settleResponseWithError(\Throwable $exception): void
    {
        if ($this->responseSettled) {
            return;
        }

        $this->responseSettled = true;
        $this->responseDeferred->reject($exception);
    }

    private function settleCompletion(bool $success): void
    {
        if ($this->completionSettled) {
            return;
        }

        $this->completionSettled = true;
        $this->completionDeferred->resolve($success);
    }
}
