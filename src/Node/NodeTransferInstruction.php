<?php

namespace enricodias\FtpServer\Node;

use enricodias\FtpServer\Exception\InvalidNodeMessageException;

/**
 * The second message on a node channel connection, sent once the control
 * node actually knows what the client wants, always after an "open"
 * request/"opened" response pair, whether that pair happened just an
 * instant earlier (the control node already knew the path) or well before
 * (a speculative guess at a specific node, made before the path was known
 * at all).
 *
 * Two shapes, discriminated by whether a target node id is present:
 *  - "proceed" ($targetNodeId === null): handle this transfer yourself,
 *    against the already-open passive listener from the "open" phase.
 *  - "forward" ($targetNodeId !== null): the file actually belongs to a
 *    different node; relay to it instead of serving directly. The
 *    target may legitimately be the very node that sent this instruction
 *    (when the guessed node turns out to be wrong and the file is
 *    actually local to the control node). The recipient does not need to
 *    treat that as a special case, it is just another node to relay to.
 *
 * LIST is included alongside RETR/STOR/APPE: a speculative guess commits
 * to a node before knowing whether the next command is even a file
 * transfer, so a storage node must also be able to serve a directory
 * listing directly if that is what the client actually asked for.
 * Directory metadata is assumed centralized/shared across the cluster
 * (only file content is node-specific), so any node's DirectoryReaderInterface
 * is expected to answer identically regardless of which node runs it.
 */
final class NodeTransferInstruction
{
    /**
     * @var string[]
     */
    private const VALID_OPERATIONS = ['LIST', 'RETR', 'STOR', 'APPE'];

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

    /**
     * @var string|null
     */
    private $targetNodeId;

    public function __construct(
        string $operation,
        string $path,
        int $offset,
        string $userIdentifier,
        string $clientIp,
        bool $validateClientIp,
        ?string $targetNodeId = null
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
        $this->targetNodeId = $targetNodeId;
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

    public function isForward(): bool
    {
        return $this->targetNodeId !== null;
    }

    public function getTargetNodeId(): string
    {
        if ($this->targetNodeId === null) {
            throw new \LogicException('This instruction is not a forward; it has no target node.');
        }

        return $this->targetNodeId;
    }

    /**
     * Returns a copy of this instruction with the forwarding target
     * removed, suitable for re-issuing toward the real owner.
     */
    public function withoutForwarding(): self
    {
        return new self($this->operation, $this->path, $this->offset, $this->userIdentifier, $this->clientIp, $this->validateClientIp);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->isForward() ? 'forward' : 'proceed',
            'operation' => $this->operation,
            'path' => $this->path,
            'offset' => $this->offset,
            'user_identifier' => $this->userIdentifier,
            'client_ip' => $this->clientIp,
            'validate_client_ip' => $this->validateClientIp,
            'target_node_id' => $this->targetNodeId,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['type', 'operation', 'path', 'offset', 'user_identifier', 'client_ip', 'validate_client_ip'] as $key) {
            if (!\array_key_exists($key, $data)) {
                throw new InvalidNodeMessageException(\sprintf('Missing "%s" field in transfer instruction.', $key));
            }
        }

        if ($data['type'] !== 'proceed' && $data['type'] !== 'forward') {
            throw new InvalidNodeMessageException(\sprintf('Unsupported instruction type "%s".', (string) $data['type']));
        }

        $targetNodeId = null;

        if ($data['type'] === 'forward') {
            if (!\array_key_exists('target_node_id', $data) || $data['target_node_id'] === null) {
                throw new InvalidNodeMessageException('A "forward" instruction requires a target_node_id.');
            }

            $targetNodeId = (string) $data['target_node_id'];
        }

        return new self(
            (string) $data['operation'],
            (string) $data['path'],
            (int) $data['offset'],
            (string) $data['user_identifier'],
            (string) $data['client_ip'],
            (bool) $data['validate_client_ip'],
            $targetNodeId
        );
    }
}
