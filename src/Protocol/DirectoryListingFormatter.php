<?php

namespace enricodias\FtpServer\Protocol;

use enricodias\FtpServer\Contract\DirectoryEntryInterface;

final class DirectoryListingFormatter
{
    /**
     * Formats entries in a simplified Unix "ls -l" style. Owner/group and
     * permission bits are fixed placeholders rather than real values, since
     * DirectoryEntryInterface does not expose that information; clients
     * only rely on the type character, size, date, and name.
     *
     * @param iterable<DirectoryEntryInterface> $entries
     */
    public static function format(iterable $entries): string
    {
        $lines = [];

        foreach ($entries as $entry) {
            $lines[] = self::formatEntry($entry);
        }

        if ($lines === []) {
            return '';
        }

        return \implode("\r\n", $lines) . "\r\n";
    }

    private static function formatEntry(DirectoryEntryInterface $entry): string
    {
        $type = $entry->isDirectory() ? 'd' : '-';

        return \sprintf(
            '%srwxr-xr-x %4d %-8s %-8s %8d %s %s',
            $type,
            1,
            'ftp',
            'ftp',
            $entry->getSize(),
            $entry->getModifiedAt()->format('M d H:i'),
            $entry->getName()
        );
    }
}
