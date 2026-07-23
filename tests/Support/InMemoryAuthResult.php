<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\AuthResultInterface;
use enricodias\FtpServer\Contract\UserInterface;

final class InMemoryAuthResult implements AuthResultInterface
{
    /**
     * @var bool
     */
    private $authenticated;

    /**
     * @var UserInterface|null
     */
    private $user;

    /**
     * @var bool
     */
    private $validateClientIp;

    private function __construct(bool $authenticated, ?UserInterface $user, bool $validateClientIp)
    {
        $this->authenticated = $authenticated;
        $this->user = $user;
        $this->validateClientIp = $validateClientIp;
    }

    public static function success(UserInterface $user, bool $validateClientIp = true): self
    {
        return new self(true, $user, $validateClientIp);
    }

    public static function failure(): self
    {
        return new self(false, null, true);
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    public function getUser(): UserInterface
    {
        if ($this->user === null) {
            throw new \LogicException('No user available for a failed authentication result.');
        }

        return $this->user;
    }

    public function shouldValidateClientIp(): bool
    {
        return $this->validateClientIp;
    }
}
