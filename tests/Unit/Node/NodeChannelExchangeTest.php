<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Node\NodeChannelExchange;
use enricodias\FtpServer\Node\NodeTransferResponse;
use enricodias\FtpServer\Tests\Support\FakeConnection;
use PHPUnit\Framework\TestCase;

final class NodeChannelExchangeTest extends TestCase
{
    public function testAnOpenedMessageResolvesTheResponse(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $response = null;
        $exchange->awaitResponse()->then(function (NodeTransferResponse $value) use (&$response): void {
            $response = $value;
        });

        $connection->receiveFromClient(\json_encode(['type' => 'opened', 'host' => '127.0.0.1', 'port' => 50000, 'expires_at' => 0]) . "\n");

        $this->assertInstanceOf(NodeTransferResponse::class, $response);
        $this->assertSame('127.0.0.1', $response->getHost());
        $this->assertSame(50000, $response->getPort());
    }

    public function testAMalformedOpenedMessageRejectsTheResponse(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reason = null;
        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });

        // Missing host/port/expires_at.
        $connection->receiveFromClient(\json_encode(['type' => 'opened']) . "\n");

        $this->assertInstanceOf(\Throwable::class, $reason);
    }

    public function testAnErrorMessageRejectsTheResponseAndFailsCompletion(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reason = null;
        $completed = null;

        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });
        $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
            $completed = $success;
        });

        $connection->receiveFromClient(\json_encode(['type' => 'error', 'error' => 'Something broke.']) . "\n");

        $this->assertInstanceOf(\Throwable::class, $reason);
        $this->assertSame('Something broke.', $reason->getMessage());
        $this->assertFalse($completed);
    }

    public function testAnErrorMessageWithoutAReasonUsesAGenericMessage(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reason = null;
        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });

        $connection->receiveFromClient(\json_encode(['type' => 'error']) . "\n");

        $this->assertInstanceOf(\Throwable::class, $reason);
        $this->assertSame('Unknown node channel error.', $reason->getMessage());
    }

    public function testAMalformedLineFailsTheExchange(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reason = null;
        $completed = null;

        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });
        $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
            $completed = $success;
        });

        $connection->receiveFromClient("not valid json\n");

        $this->assertInstanceOf(\Throwable::class, $reason);
        $this->assertFalse($completed);
    }

    public function testAMalformedLineAfterTheResponseAlreadyArrivedOnlyFailsCompletion(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $responseRejected = false;
        $completed = null;

        $exchange->awaitResponse()->then(function (): void {
        }, function () use (&$responseRejected): void {
            $responseRejected = true;
        });
        $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
            $completed = $success;
        });

        $connection->receiveFromClient(\json_encode(['type' => 'opened', 'host' => '127.0.0.1', 'port' => 50000, 'expires_at' => 0]) . "\n");
        $connection->receiveFromClient("not valid json\n");

        $this->assertFalse($responseRejected);
        $this->assertFalse($completed);
    }

    public function testASecondErrorMessageAfterTheFirstIsIgnored(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reasons = [];
        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reasons): void {
            $reasons[] = $exception;
        });

        $connection->receiveFromClient(\json_encode(['type' => 'error', 'error' => 'First failure.']) . "\n");
        $connection->receiveFromClient(\json_encode(['type' => 'error', 'error' => 'Second failure.']) . "\n");

        $this->assertCount(1, $reasons);
        $this->assertSame('First failure.', $reasons[0]->getMessage());
    }

    public function testTheConnectionClosingBeforeAnyResponseFailsTheExchange(): void
    {
        $connection = new FakeConnection();
        $exchange = new NodeChannelExchange($connection);

        $reason = null;
        $completed = null;

        $exchange->awaitResponse()->then(null, function (\Throwable $exception) use (&$reason): void {
            $reason = $exception;
        });
        $exchange->awaitCompletion()->then(function (bool $success) use (&$completed): void {
            $completed = $success;
        });

        $connection->close();

        $this->assertInstanceOf(\Throwable::class, $reason);
        $this->assertFalse($completed);
    }
}
