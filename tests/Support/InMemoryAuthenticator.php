<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Contract\AuthResultInterface;

final class InMemoryAuthenticator implements AuthenticatorInterface
{
    /**
     * @var array<string, string>
     */
    private $credentials;

    /**
     * @param array<string, string> $credentials Username => password.
     */
    public function __construct(array $credentials)
    {
        $this->credentials = $credentials;
    }

    public function authenticate(string $username, string $password): AuthResultInterface
    {
        if (!\array_key_exists($username, $this->credentials)) {
            return InMemoryAuthResult::failure();
        }

        if ($this->credentials[$username] !== $password) {
            return InMemoryAuthResult::failure();
        }

        return InMemoryAuthResult::success(new InMemoryUser($username));
    }
}
