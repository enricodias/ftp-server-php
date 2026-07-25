<?php

namespace enricodias\FtpServer\Tests\Support;

use Evenement\EventEmitterTrait;
use React\Socket\ConnectionInterface;
use React\Stream\Util;
use React\Stream\WritableStreamInterface;

/**
 * A real (not mocked) React\Socket\ConnectionInterface double, so pipe()
 * and its 'data'/'end'/'close' event wiring work exactly like a real
 * socket. Used to unit test the data command handlers without opening a
 * real TCP connection.
 */
final class FakeConnection implements ConnectionInterface
{
    use EventEmitterTrait;

    /**
     * @var string
     */
    public $written = '';

    /**
     * @var bool
     */
    public $closed = false;

    /**
     * @var bool
     */
    private $readable = true;

    /**
     * @var bool
     */
    private $writable = true;

    public function isReadable(): bool
    {
        return $this->readable;
    }

    public function isWritable(): bool
    {
        return $this->writable;
    }

    public function pause(): void
    {
    }

    public function resume(): void
    {
    }

    /**
     * @return WritableStreamInterface
     */
    public function pipe(WritableStreamInterface $dest, array $options = [])
    {
        return Util::pipe($this, $dest, $options);
    }

    public function write($data): bool
    {
        $this->written .= $data;

        return true;
    }

    public function end($data = null): void
    {
        if ($data !== null) {
            $this->write($data);
        }

        $this->writable = false;
        $this->close();
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        $this->readable = false;
        $this->writable = false;
        $this->emit('close');
    }

    /**
     * Simulates the remote client sending bytes over this connection.
     */
    public function receiveFromClient(string $data): void
    {
        $this->emit('data', [$data]);
    }

    /**
     * Simulates the remote client finishing its upload and disconnecting.
     */
    public function endFromClient(): void
    {
        $this->emit('end');
        $this->close();
    }

    public function getRemoteAddress(): ?string
    {
        return 'tcp://203.0.113.1:12345';
    }

    public function getLocalAddress(): ?string
    {
        return 'tcp://203.0.113.10:21';
    }
}
