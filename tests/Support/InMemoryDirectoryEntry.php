<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Contract\DirectoryEntryInterface;

final class InMemoryDirectoryEntry implements DirectoryEntryInterface
{
    /**
     * @var string
     */
    private $name;

    /**
     * @var bool
     */
    private $isDirectory;

    /**
     * @var int
     */
    private $size;

    /**
     * @var \DateTimeImmutable
     */
    private $modifiedAt;

    public function __construct(string $name, bool $isDirectory, int $size, \DateTimeImmutable $modifiedAt)
    {
        $this->name = $name;
        $this->isDirectory = $isDirectory;
        $this->size = $size;
        $this->modifiedAt = $modifiedAt;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isDirectory(): bool
    {
        return $this->isDirectory;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getModifiedAt(): \DateTimeImmutable
    {
        return $this->modifiedAt;
    }
}
