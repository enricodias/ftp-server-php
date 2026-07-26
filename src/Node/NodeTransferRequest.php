<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;

/**
 * A request from a control node to a storage node: "open a passive port
 * and perform this transfer on behalf of a client I've already
 * authenticated." Sent as the first message on a node channel connection.
 */
final class NodeTransferRequest
{
    /**
     * @var string[]
     */
    private const VALID_OPERATIONS = ['RETR', 'STOR', 'APPE'];

    /**
     * @var string
     */
    private $operation;

    /**
     * @var string
     */
    private $path;

    /**
     * @var int
     */
    private $offset;

    /**
     * @var string
     */
    private $userIdentifier;

    /**
     * @var string
     */
    private $clientIp;

    /**
     * @var bool
     */
    private $validateClientIp;

    public function __construct(
        string $operation,
        string $path,
        int $offset,
        string $userIdentifier,
        string $clientIp,
        bool $validateClientIp
    ) {
        if (!\in_array($operation, self::VALID_OPERATIONS, true)) {
            throw new InvalidNodeMessageException(\sprintf('Unsupported operation "%s".', $operation));
        }

        $this->operation = $operation;
        $this->path = $path;
        $this->offset = $offset;
        $this->userIdentifier = $userIdentifier;
        $this->clientIp = $clientIp;
        $this->validateClientIp = $validateClientIp;
    }

    public function getOperation(): string
    {
        return $this->operation;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    public function getUserIdentifier(): string
    {
        return $this->userIdentifier;
    }

    public function getClientIp(): string
    {
        return $this->clientIp;
    }

    public function shouldValidateClientIp(): bool
    {
        return $this->validateClientIp;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'operation' => $this->operation,
            'path' => $this->path,
            'offset' => $this->offset,
            'user_identifier' => $this->userIdentifier,
            'client_ip' => $this->clientIp,
            'validate_client_ip' => $this->validateClientIp,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['operation', 'path', 'offset', 'user_identifier', 'client_ip', 'validate_client_ip'] as $key) {
            if (!\array_key_exists($key, $data)) {
                throw new InvalidNodeMessageException(\sprintf('Missing "%s" field in transfer request.', $key));
            }
        }

        return new self(
            (string) $data['operation'],
            (string) $data['path'],
            (int) $data['offset'],
            (string) $data['user_identifier'],
            (string) $data['client_ip'],
            (bool) $data['validate_client_ip']
        );
    }
}
