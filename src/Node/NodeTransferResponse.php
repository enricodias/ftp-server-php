<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;

/**
 * A storage node's reply to a NodeTransferRequest: where the client should
 * connect to actually transfer the file, and until when that passive
 * listener will stay open.
 */
final class NodeTransferResponse
{
    /**
     * @var string
     */
    private $host;

    /**
     * @var int
     */
    private $port;

    /**
     * @var int
     */
    private $expiresAt;

    public function __construct(string $host, int $port, int $expiresAt)
    {
        $this->host = $host;
        $this->port = $port;
        $this->expiresAt = $expiresAt;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'expires_at' => $this->expiresAt,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['host', 'port', 'expires_at'] as $key) {
            if (!\array_key_exists($key, $data)) {
                throw new InvalidNodeMessageException(\sprintf('Missing "%s" field in transfer response.', $key));
            }
        }

        return new self((string) $data['host'], (int) $data['port'], (int) $data['expires_at']);
    }
}
