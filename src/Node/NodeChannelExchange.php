<?php

namespace enricodias\FtpServer\Node;

use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Socket\ConnectionInterface;

/**
 * Wraps one node channel connection from the calling (control node) side:
 * exposes the initial NodeTransferResponse and, separately, a promise for
 * the later completion signal, since both arrive as two messages on the
 * same long-lived connection.
 */
final class NodeChannelExchange
{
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
    private $responseReceived = false;

    /**
     * @var bool
     */
    private $completionSettled = false;

    public function __construct(ConnectionInterface $connection)
    {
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
            if (!$this->responseReceived) {
                $this->responseReceived = true;
                $this->responseDeferred->reject(new \RuntimeException('Connection closed before a response was received.'));
            }

            $this->settleCompletion(false);
        });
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
        if (!$this->responseReceived) {
            $this->responseReceived = true;

            if (\array_key_exists('error', $message)) {
                $this->responseDeferred->reject(new \RuntimeException((string) $message['error']));
                $this->settleCompletion(false);

                return;
            }

            try {
                $response = NodeTransferResponse::fromArray($message);
            } catch (\Throwable $exception) {
                $this->responseDeferred->reject($exception);
                $this->settleCompletion(false);

                return;
            }

            $this->responseDeferred->resolve($response);

            return;
        }

        $success = \array_key_exists('status', $message) && $message['status'] === 'complete';
        $this->settleCompletion($success);
    }

    private function onError(\Throwable $exception): void
    {
        if (!$this->responseReceived) {
            $this->responseDeferred->reject($exception);
        }

        $this->settleCompletion(false);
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
