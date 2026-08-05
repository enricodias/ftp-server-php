<?php

namespace enricodias\FtpServer\Tests\Unit\Connection;

use enricodias\FtpServer\Connection\AddressHelper;
use PHPUnit\Framework\TestCase;

final class AddressHelperTest extends TestCase
{
    public function testItExtractsTheHostFromATcpAddress(): void
    {
        $this->assertSame('203.0.113.10', AddressHelper::extractHost('tcp://203.0.113.10:21'));
    }

    public function testItExtractsTheHostFromATlsAddress(): void
    {
        $this->assertSame('203.0.113.10', AddressHelper::extractHost('tls://203.0.113.10:21'));
    }

    public function testItFallsBackToLocalhostWhenTheAddressIsNull(): void
    {
        $this->assertSame('127.0.0.1', AddressHelper::extractHost(null));
    }

    public function testItReturnsTheAddressUnchangedWhenThereIsNoPort(): void
    {
        $this->assertSame('203.0.113.10', AddressHelper::extractHost('203.0.113.10'));
    }
}
