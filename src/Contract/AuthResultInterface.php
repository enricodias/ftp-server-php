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

    /**
     * An initial guess, in a clustered deployment, at which node this
     * user's files are most likely to be on, used only as a starting
     * point for a passive-mode data connection before the requested path
     * is even known. Null means "assume local". The server continuously
     * corrects this guess from then on based on where files actually turn
     * out to be, so this only matters for a user's very first transfer (or
     * after a long idle period); it is never required to be accurate.
     */
    public function getPreferredNodeId(): ?string;
}
