<?php

namespace enricodias\FtpServer\Contract;

/**
 * The outcome of an authentication attempt.
 */
interface AuthResultInterface
{
    public function isAuthenticated(): bool;

    /**
     * Only meaningful when isAuthenticated() returns true.
     */
    public function getUser(): UserInterface;

    /**
     * Whether the server should validate that the client's data connection
     * originates from the same IP as its control connection.
     *
     * Some ISPs use IP pools that can change the client's address between
     * requests, so this must be configurable per user rather than globally.
     */
    public function shouldValidateClientIp(): bool;
}
