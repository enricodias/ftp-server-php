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

    /**
     * @var string|null
     */
    private $preferredNodeId;

    private function __construct(bool $authenticated, ?UserInterface $user, bool $validateClientIp, ?string $preferredNodeId)
    {
        $this->authenticated = $authenticated;
        $this->user = $user;
        $this->validateClientIp = $validateClientIp;
        $this->preferredNodeId = $preferredNodeId;
    }

    public static function success(UserInterface $user, bool $validateClientIp = true, ?string $preferredNodeId = null): self
    {
        return new self(true, $user, $validateClientIp, $preferredNodeId);
    }

    public static function failure(): self
    {
        return new self(false, null, true, null);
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

    public function getPreferredNodeId(): ?string
    {
        return $this->preferredNodeId;
    }
}
