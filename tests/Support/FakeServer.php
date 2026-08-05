<?php

namespace enricodias\FtpServer\Tests\Support;

use Evenement\EventEmitterTrait;
use React\Socket\ServerInterface;

/**
 * A minimal, fully controllable ServerInterface double: lets a test fire
 * connection/error events on demand, and records whether close() was
 * called, without needing a real bound socket.
 */
final class FakeServer implements ServerInterface
{
    use EventEmitterTrait;

    /**
     * @var bool
     */
    public $closed = false;

    /**
     * @var string|null
     */
    private $address;

    public function __construct(?string $address = 'tcp://0.0.0.0:12345')
    {
        $this->address = $address;
    }

    public function getAddress()
    {
        return $this->address;
    }

    public function pause()
    {
    }

    public function resume()
    {
    }

    public function close()
    {
        $this->closed = true;
    }
}
