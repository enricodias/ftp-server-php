<?php

namespace enricodias\FtpServer\Config;

use enricodias\FtpServer\Exception\InvalidConfigException;

final class TlsCertificate
{
    /**
     * @var string
     */
    private $certificatePath;

    /**
     * @var string
     */
    private $privateKeyPath;

    public function __construct(string $certificatePath, string $privateKeyPath)
    {
        if ($certificatePath === '') {
            throw new InvalidConfigException('TLS certificate path must not be empty.');
        }

        if ($privateKeyPath === '') {
            throw new InvalidConfigException('TLS private key path must not be empty.');
        }

        $certificate = self::readCertificate($certificatePath);
        $privateKey = self::readPrivateKey($privateKeyPath);

        if (!\openssl_x509_check_private_key($certificate, $privateKey)) {
            throw new InvalidConfigException('The TLS private key does not match the certificate.');
        }

        $this->certificatePath = $certificatePath;
        $this->privateKeyPath = $privateKeyPath;
    }

    /**
     * @return resource|\OpenSSLCertificate
     */
    private static function readCertificate(string $path)
    {
        $contents = self::readFile($path, 'TLS certificate');

        // openssl_x509_read() still warns on invalid PEM content; there is
        // no cheap way to pre-validate that without parsing it ourselves.
        $certificate = @\openssl_x509_read($contents);

        if ($certificate === false) {
            throw new InvalidConfigException(\sprintf('TLS certificate file "%s" does not contain a valid X.509 certificate.', $path));
        }

        return $certificate;
    }

    /**
     * @return resource|\OpenSSLAsymmetricKey
     */
    private static function readPrivateKey(string $path)
    {
        $contents = self::readFile($path, 'TLS private key');
        $privateKey = \openssl_pkey_get_private($contents);

        if ($privateKey === false) {
            throw new InvalidConfigException(\sprintf('TLS private key file "%s" does not contain a valid private key (it may be missing, unreadable, or passphrase-protected, which is not supported).', $path));
        }

        return $privateKey;
    }

    private static function readFile(string $path, string $label): string
    {
        if (!\is_file($path) || !\is_readable($path)) {
            throw new InvalidConfigException(\sprintf('%s file "%s" was not found or is not readable.', $label, $path));
        }

        return \file_get_contents($path);
    }

    public function getCertificatePath(): string
    {
        return $this->certificatePath;
    }

    public function getPrivateKeyPath(): string
    {
        return $this->privateKeyPath;
    }

    /**
     * @return array<string, string>
     */
    public function toStreamContext(): array
    {
        return [
            'local_cert' => $this->certificatePath,
            'local_pk' => $this->privateKeyPath,
        ];
    }
}
