<?php

namespace enricodias\FtpServer\Protocol;

final class PathResolver
{
    public static function resolve(string $workingDirectory, string $target): string
    {
        if ($target === '') {
            return $workingDirectory;
        }

        $base = self::isAbsolute($target) ? '/' : $workingDirectory;
        $combined = \rtrim($base, '/') . '/' . $target;

        return self::normalize($combined);
    }

    private static function isAbsolute(string $path): bool
    {
        return \strncmp($path, '/', 1) === 0;
    }

    private static function normalize(string $path): string
    {
        $segments = \explode('/', $path);
        $resolved = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                \array_pop($resolved);
                continue;
            }

            $resolved[] = $segment;
        }

        return '/' . \implode('/', $resolved);
    }
}
