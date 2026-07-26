<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Contract\UserInterface;

/**
 * Reconstructs a UserInterface on the storage node from just the
 * identifier string carried over the node channel. UserInterface is
 * deliberately an opaque handle (see Contract\UserInterface), the package
 * never inspects it beyond getIdentifier(), so any implementation with a
 * matching identifier is behaviorally equivalent for the storage contracts.
 */
final class RemoteUser implements UserInterface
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
