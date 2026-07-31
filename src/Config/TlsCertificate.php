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

        $this->certificatePath = $certificatePath;
        $this->privateKeyPath = $privateKeyPath;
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
