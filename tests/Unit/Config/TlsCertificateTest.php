<?php

namespace enricodias\FtpServer\Tests\Unit\Config;

use enricodias\FtpServer\Config\TlsCertificate;
use enricodias\FtpServer\Exception\InvalidConfigException;
use PHPUnit\Framework\TestCase;

final class TlsCertificateTest extends TestCase
{
    private const CERT_PATH = __DIR__ . '/../../Support/certs/node.crt';
    private const KEY_PATH = __DIR__ . '/../../Support/certs/node.key';

    public function testItStoresPaths(): void
    {
        $tls = new TlsCertificate(self::CERT_PATH, self::KEY_PATH);

        $this->assertSame(self::CERT_PATH, $tls->getCertificatePath());
        $this->assertSame(self::KEY_PATH, $tls->getPrivateKeyPath());
    }

    public function testItRejectsAnEmptyCertificatePath(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate('', self::KEY_PATH);
    }

    public function testItRejectsAnEmptyPrivateKeyPath(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate(self::CERT_PATH, '');
    }

    public function testItRejectsAMissingCertificateFile(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate('/path/does-not-exist.crt', self::KEY_PATH);
    }

    public function testItRejectsAMissingPrivateKeyFile(): void
    {
        $this->expectException(InvalidConfigException::class);

        new TlsCertificate(self::CERT_PATH, '/path/does-not-exist.key');
    }

    public function testItRejectsAFileThatIsNotAValidCertificate(): void
    {
        $notACertificate = \tempnam(\sys_get_temp_dir(), 'ftp-server-php-test-');
        \file_put_contents($notACertificate, 'not a certificate');

        try {
            $this->expectException(InvalidConfigException::class);

            new TlsCertificate($notACertificate, self::KEY_PATH);
        } finally {
            \unlink($notACertificate);
        }
    }

    public function testItRejectsAFileThatIsNotAValidPrivateKey(): void
    {
        $notAKey = \tempnam(\sys_get_temp_dir(), 'ftp-server-php-test-');
        \file_put_contents($notAKey, 'not a private key');

        try {
            $this->expectException(InvalidConfigException::class);

            new TlsCertificate(self::CERT_PATH, $notAKey);
        } finally {
            \unlink($notAKey);
        }
    }

    public function testItRejectsAPrivateKeyThatDoesNotMatchTheCertificate(): void
    {
        $mismatchedKeyPath = \tempnam(\sys_get_temp_dir(), 'ftp-server-php-test-');
        $unrelatedKey = \openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        \openssl_pkey_export_to_file($unrelatedKey, $mismatchedKeyPath);

        try {
            $this->expectException(InvalidConfigException::class);

            new TlsCertificate(self::CERT_PATH, $mismatchedKeyPath);
        } finally {
            \unlink($mismatchedKeyPath);
        }
    }
}
