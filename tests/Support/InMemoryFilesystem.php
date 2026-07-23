<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Exception\StorageOperationException;

/**
 * A minimal in-memory virtual filesystem used to back the InMemory*
 * contract implementations. Not part of the shipped package: this exists
 * so the server can be exercised end-to-end (in tests, and via
 * examples/serve.php for manual testing with a real FTP client) without
 * needing a real storage backend.
 */
final class InMemoryFilesystem
{
    /**
     * @var array<string, array{type: string, content: string, modifiedAt: \DateTimeImmutable}>
     */
    private $entries = [];

    public function exists(string $path): bool
    {
        if ($path === '/') {
            return true;
        }

        return \array_key_exists($path, $this->entries);
    }

    public function isDirectory(string $path): bool
    {
        if ($path === '/') {
            return true;
        }

        if (!$this->exists($path)) {
            return false;
        }

        return $this->entries[$path]['type'] === 'dir';
    }

    /**
     * @return InMemoryDirectoryEntry[]
     */
    public function list(string $path): array
    {
        if (!$this->isDirectory($path)) {
            throw new StorageOperationException('Not a directory.');
        }

        $prefix = \rtrim($path, '/') . '/';
        $entries = [];

        foreach ($this->entries as $entryPath => $entry) {
            if (\strpos($entryPath, $prefix) !== 0) {
                continue;
            }

            $remainder = \substr($entryPath, \strlen($prefix));

            if (\strpos($remainder, '/') !== false) {
                continue;
            }

            $entries[] = new InMemoryDirectoryEntry(
                $remainder,
                $entry['type'] === 'dir',
                \strlen($entry['content']),
                $entry['modifiedAt']
            );
        }

        return $entries;
    }

    public function createDirectory(string $path): void
    {
        $this->assertParentExists($path);

        if ($this->exists($path)) {
            throw new StorageOperationException('File or directory already exists.');
        }

        $this->entries[$path] = ['type' => 'dir', 'content' => '', 'modifiedAt' => new \DateTimeImmutable()];
    }

    public function deleteDirectory(string $path): void
    {
        if (!$this->isDirectory($path)) {
            throw new StorageOperationException('Not a directory.');
        }

        if (\count($this->list($path)) > 0) {
            throw new StorageOperationException('Directory is not empty.');
        }

        unset($this->entries[$path]);
    }

    public function deleteFile(string $path): void
    {
        if (!$this->exists($path)) {
            throw new StorageOperationException('No such file.');
        }

        if ($this->isDirectory($path)) {
            throw new StorageOperationException('Path is a directory.');
        }

        unset($this->entries[$path]);
    }

    public function rename(string $from, string $to): void
    {
        if (!$this->exists($from)) {
            throw new StorageOperationException('Source path does not exist.');
        }

        if ($this->exists($to)) {
            throw new StorageOperationException('Destination already exists.');
        }

        $this->entries[$to] = $this->entries[$from];
        unset($this->entries[$from]);
    }

    public function createFile(string $path, string $content = ''): void
    {
        $this->assertParentExists($path);

        $this->entries[$path] = ['type' => 'file', 'content' => $content, 'modifiedAt' => new \DateTimeImmutable()];
    }

    private function assertParentExists(string $path): void
    {
        $parent = \rtrim(\dirname($path), '/');

        if ($parent === '') {
            $parent = '/';
        }

        if (!$this->isDirectory($parent)) {
            throw new StorageOperationException('Parent directory does not exist.');
        }
    }
}
