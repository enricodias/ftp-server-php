<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Contract\DirectoryEntryInterface;
use enricodias\FtpServer\Protocol\DirectoryListingFormatter;
use PHPUnit\Framework\TestCase;

final class DirectoryListingFormatterTest extends TestCase
{
    public function testItReturnsAnEmptyStringForNoEntries(): void
    {
        $this->assertSame('', DirectoryListingFormatter::format([]));
    }

    public function testItFormatsAFileEntry(): void
    {
        $entry = $this->createEntry('report.txt', false, 1234, new \DateTimeImmutable('2024-03-15 10:30:00'));

        $body = DirectoryListingFormatter::format([$entry]);

        $this->assertStringStartsWith('-rwxr-xr-x', $body);
        $this->assertStringContainsString('report.txt', $body);
        $this->assertStringContainsString('1234', $body);
        $this->assertStringEndsWith("\r\n", $body);
    }

    public function testItFormatsADirectoryEntry(): void
    {
        $entry = $this->createEntry('reports', true, 0, new \DateTimeImmutable('2024-03-15 10:30:00'));

        $body = DirectoryListingFormatter::format([$entry]);

        $this->assertStringStartsWith('drwxr-xr-x', $body);
    }

    public function testItFormatsMultipleEntriesOnSeparateLines(): void
    {
        $entries = [
            $this->createEntry('a.txt', false, 1, new \DateTimeImmutable()),
            $this->createEntry('b.txt', false, 2, new \DateTimeImmutable()),
        ];

        $body = DirectoryListingFormatter::format($entries);

        $this->assertSame(2, \substr_count($body, "\r\n"));
    }

    private function createEntry(string $name, bool $isDirectory, int $size, \DateTimeImmutable $modifiedAt): DirectoryEntryInterface
    {
        $entry = $this->createMock(DirectoryEntryInterface::class);
        $entry->method('getName')->willReturn($name);
        $entry->method('isDirectory')->willReturn($isDirectory);
        $entry->method('getSize')->willReturn($size);
        $entry->method('getModifiedAt')->willReturn($modifiedAt);

        return $entry;
    }
}
