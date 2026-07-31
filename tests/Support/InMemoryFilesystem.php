<?php

namespace enricodias\FtpServer\Tests\Support;

use enricodias\FtpServer\Exception\StorageOperationException;

/**
 * A minimal virtual filesystem used to back the InMemory* contract
 * implementations. This exists so the server can be exercised end-to-end
 * (in tests, and via examples/serve.php for manual testing with a real client)
 * without needing a real storage backend.
 *
 * Directory/file metadata (type, modification time) lives in memory, but
 * file content is backed by real temporary files on disk, purely as an
 * implementation detail. InMemoryFileReader/InMemoryFileWriter adapt the
 * plain fopen() resources returned here into the ReadableStreamInterface/
 * WritableStreamInterface the FileReaderInterface/FileWriterInterface
 * contracts actually require, demonstrating the pattern a real disk-backed
 * consumer would use.
 */
final class InMemoryFilesystem
{
    /**
     * @var array<string, array{type: string, modifiedAt: \DateTimeImmutable}>
     */
    private $entries = [];

    /**
     * @var string
     */
    private $storageDirectory;

    public function __construct()
    {
        $this->storageDirectory = \sys_get_temp_dir() . '/ftp-server-fixture-' . \bin2hex(\random_bytes(8));
        \mkdir($this->storageDirectory, 0700, true);
    }

    public function __destruct()
    {
        $files = \glob($this->storageDirectory . '/*');

        if ($files !== false) {
            foreach ($files as $file) {
                if (\is_file($file)) {
                    \unlink($file);
                }
            }
        }

        if (\is_dir($this->storageDirectory)) {
            \rmdir($this->storageDirectory);
        }
    }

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

            $isDirectory = $entry['type'] === 'dir';
            $size = $isDirectory ? 0 : (int) \filesize($this->storagePathFor($entryPath));

            $entries[] = new InMemoryDirectoryEntry($remainder, $isDirectory, $size, $entry['modifiedAt']);
        }

        return $entries;
    }

    public function createDirectory(string $path): void
    {
        $this->assertParentExists($path);

        if ($this->exists($path)) {
            throw new StorageOperationException('File or directory already exists.');
        }

        $this->entries[$path] = ['type' => 'dir', 'modifiedAt' => new \DateTimeImmutable()];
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

        $storagePath = $this->storagePathFor($path);

        if (\is_file($storagePath)) {
            \unlink($storagePath);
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

        if (!$this->isDirectory($from)) {
            \rename($this->storagePathFor($from), $this->storagePathFor($to));
        }

        $this->entries[$to] = $this->entries[$from];
        unset($this->entries[$from]);
    }

    public function createFile(string $path, string $content = ''): void
    {
        $this->assertParentExists($path);

        \file_put_contents($this->storagePathFor($path), $content);
        $this->entries[$path] = ['type' => 'file', 'modifiedAt' => new \DateTimeImmutable()];
    }

    /**
     * @return resource
     */
    public function openWriteResource(string $path, bool $append)
    {
        $this->assertParentExists($path);

        if (!$append || !$this->exists($path)) {
            $this->entries[$path] = ['type' => 'file', 'modifiedAt' => new \DateTimeImmutable()];
        }

        return \fopen($this->storagePathFor($path), $append ? 'ab' : 'wb');
    }

    /**
     * @return resource
     */
    public function openReadResource(string $path, int $offset)
    {
        if (!$this->exists($path) || $this->isDirectory($path)) {
            throw new StorageOperationException('No such file.');
        }

        $resource = \fopen($this->storagePathFor($path), 'rb');
        \fseek($resource, $offset);

        return $resource;
    }

    public function getSize(string $path): int
    {
        if (!$this->exists($path) || $this->isDirectory($path)) {
            throw new StorageOperationException('No such file.');
        }

        return (int) \filesize($this->storagePathFor($path));
    }

    public function readContent(string $path): string
    {
        if (!$this->exists($path) || $this->isDirectory($path)) {
            throw new StorageOperationException('No such file.');
        }

        return (string) \file_get_contents($this->storagePathFor($path));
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

    private function storagePathFor(string $path): string
    {
        return $this->storageDirectory . '/' . \sha1($path);
    }
}