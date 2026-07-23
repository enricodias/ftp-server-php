<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Protocol\PathResolver;
use PHPUnit\Framework\TestCase;

final class PathResolverTest extends TestCase
{
    /**
     * @dataProvider pathProvider
     */
    public function testResolve(string $workingDirectory, string $target, string $expected): void
    {
        $this->assertSame($expected, PathResolver::resolve($workingDirectory, $target));
    }

    public function pathProvider(): array
    {
        return [
            'empty target stays in place' => ['/home/user', '', '/home/user'],
            'relative target' => ['/home/user', 'documents', '/home/user/documents'],
            'absolute target' => ['/home/user', '/etc', '/etc'],
            'parent directory' => ['/home/user/documents', '..', '/home/user'],
            'cannot escape root' => ['/', '../../..', '/'],
            'dot segments are ignored' => ['/home/user', './documents/./reports', '/home/user/documents/reports'],
            'double slashes are collapsed' => ['/home/user', '//documents//reports', '/documents/reports'],
        ];
    }
}
