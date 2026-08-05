<?php

namespace enricodias\FtpServer\Tests\Unit\Connection;

use enricodias\FtpServer\Connection\PassiveChannelManager;
use enricodias\FtpServer\Config\PortRange;
use PHPUnit\Framework\TestCase;

final class PassiveChannelManagerTest extends TestCase
{
    public function testItRejectsOpeningASecureListenerWithoutATlsCertificateConfigured(): void
    {
        $manager = new PassiveChannelManager(new PortRange(50000, 50100), 10);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot open a secure passive listener without a TLS certificate configured.');

        $manager->open('127.0.0.1', true);
    }
}
