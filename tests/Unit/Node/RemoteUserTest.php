<?php

namespace enricodias\FtpServer\Tests\Unit\Node;

use enricodias\FtpServer\Node\RemoteUser;
use PHPUnit\Framework\TestCase;

final class RemoteUserTest extends TestCase
{
    public function testItExposesTheGivenIdentifier(): void
    {
        $user = new RemoteUser('tester');

        $this->assertSame('tester', $user->getIdentifier());
    }
}
