<?php

namespace enricodias\FtpServer\Contract;

/**
 * A single entry returned by DirectoryReaderInterface::list().
 */
interface DirectoryEntryInterface
{
    public function getName(): string;

    public function isDirectory(): bool;

    public function getSize(): int;

    public function getModifiedAt(): \DateTimeImmutable;
}
