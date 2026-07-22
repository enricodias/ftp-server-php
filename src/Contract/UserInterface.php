<?php

namespace enricodias\FtpServer\Contract;

/**
 * Represents an authenticated user.
 *
 * The package treats this as an opaque handle: it never inspects the
 * identifier itself, it only passes it back into the other contracts so
 * the consumer can enforce per-user access rules.
 */
interface UserInterface
{
    public function getIdentifier(): string;
}
