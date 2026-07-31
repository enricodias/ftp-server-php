<?php

namespace enricodias\FtpServer\Protocol;

use enricodias\FtpServer\Contract\UserInterface;

final class Session
{
    public const TYPE_ASCII = 'A';
    public const TYPE_BINARY = 'I';

    public const PROTECTION_CLEAR = 'C';
    public const PROTECTION_PRIVATE = 'P';

    /**
     * @var string|null
     */
    private $pendingUsername;

    /**
     * @var UserInterface|null
     */
    private $user;

    /**
     * @var bool
     */
    private $validateClientIp = true;

    /**
     * @var string
     */
    private $workingDirectory = '/';

    /**
     * @var string
     */
    private $transferType = self::TYPE_ASCII;

    /**
     * @var string|null
     */
    private $renameFrom;

    /**
     * @var int
     */
    private $restartOffset = 0;

    /**
     * @var bool
     */
    private $secure = false;

    /**
     * @var string
     */
    private $dataProtectionLevel = self::PROTECTION_CLEAR;

    public function isSecure(): bool
    {
        return $this->secure;
    }

    public function markSecure(): void
    {
        $this->secure = true;
    }

    public function getDataProtectionLevel(): string
    {
        return $this->dataProtectionLevel;
    }

    public function setDataProtectionLevel(string $level): void
    {
        $this->dataProtectionLevel = $level;
    }

    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }

    public function getUser(): UserInterface
    {
        if ($this->user === null) {
            throw new \LogicException('No authenticated user in this session.');
        }

        return $this->user;
    }

    public function startLogin(string $username): void
    {
        $this->pendingUsername = $username;
        $this->user = null;
    }

    public function getPendingUsername(): ?string
    {
        return $this->pendingUsername;
    }

    public function completeLogin(UserInterface $user, bool $validateClientIp): void
    {
        $this->user = $user;
        $this->validateClientIp = $validateClientIp;
        $this->pendingUsername = null;
    }

    public function failLogin(): void
    {
        $this->pendingUsername = null;
    }

    public function shouldValidateClientIp(): bool
    {
        return $this->validateClientIp;
    }

    public function getWorkingDirectory(): string
    {
        return $this->workingDirectory;
    }

    public function setWorkingDirectory(string $path): void
    {
        $this->workingDirectory = $path;
    }

    public function getTransferType(): string
    {
        return $this->transferType;
    }

    public function setTransferType(string $type): void
    {
        $this->transferType = $type;
    }

    public function getRenameFrom(): ?string
    {
        return $this->renameFrom;
    }

    public function setRenameFrom(?string $path): void
    {
        $this->renameFrom = $path;
    }

    public function getRestartOffset(): int
    {
        return $this->restartOffset;
    }

    public function setRestartOffset(int $offset): void
    {
        $this->restartOffset = $offset;
    }

    public function resetRestartOffset(): void
    {
        $this->restartOffset = 0;
    }
}
