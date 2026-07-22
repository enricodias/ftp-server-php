<?php

namespace enricodias\FtpServer\Tests\Unit\Config;

use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Exception\InvalidConfigException;
use PHPUnit\Framework\TestCase;

final class TlsCertificateTest extends TestCase
{
    public function testItStoresPaths(): void
    {
        $tls = new TlsCertificate('/path/cert.pem', '/path/key.pem');

        $this->assertSame('/path/cert.pem', $tls->getCertificatePath());
        $this->assertSame('/path/key.pem', $tls->getPrivateKeyPath());
    }

    public function testItRejectsAnEmptyCertificatePath(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate('', '/path/key.pem');
    }

    public function testItRejectsAnEmptyPrivateKeyPath(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate('/path/cert.pem', '');
    }
}
