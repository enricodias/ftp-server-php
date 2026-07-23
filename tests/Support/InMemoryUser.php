<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\UserInterface;

final class InMemoryUser implements UserInterface
{
    /**
     * @var string
     */
    private $identifier;

    public function __construct(string $identifier)
    {
        $this->identifier = $identifier;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }
}
