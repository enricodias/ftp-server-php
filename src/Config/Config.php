<?php

namespace enricodias\FtpServer\Config;

use enricodias\FtpServer\Exception\InvalidConfigException;

final class Config
{
    /**
     * @var int
     */
    private $mainPort;

    /**
     * @var PortRange
     */
    private $passivePortRange;

    /**
     * @var TlsCertificate|null
     */
    private $tls;

    /**
     * @var string|null
     */
    private $nodeId;

    /**
     * @var int|null
     */
    private $nodeChannelPort;

    /**
     * @var array<string, ClusterNode>
     */
    private $nodes;

    /**
     * @var string|null
     */
    private $sharedSecret;

    /**
     * @var int
     */
    private $controlIdleTimeout;

    /**
     * @var int
     */
    private $passiveListenerTimeout;

    /**
     * @var int
     */
    private $nodeChannelTimeout;

    /**
     * The same TLS certificate secures both explicit FTPS (client-facing)
     * and the inter-node coordination channel.
     *
     * Clustering is optional: leave $nodeId, $nodeChannelPort, $nodes and
     * $sharedSecret unset to run as a single, non-clustered server. To
     * enable clustering, all four must be provided together, and $tls
     * becomes required since the node channel is always secured with TLS.
     *
     * @param ClusterNode[] $nodes Every node in the cluster, including this one.
     */
    public function __construct(
        int $mainPort,
        PortRange $passivePortRange,
        ?TlsCertificate $tls = null,
        ?string $nodeId = null,
        ?int $nodeChannelPort = null,
        array $nodes = [],
        ?string $sharedSecret = null,
        int $controlIdleTimeout = 300,
        int $passiveListenerTimeout = 30,
        int $nodeChannelTimeout = 10
    ) {
        $this->assertPort($mainPort, 'Main port');
        $this->assertPortNotInRange($mainPort, $passivePortRange, 'Main port');

        if ($controlIdleTimeout < 1) {
            throw new InvalidConfigException('Control idle timeout must be a positive integer.');
        }

        if ($passiveListenerTimeout < 1) {
            throw new InvalidConfigException('Passive listener timeout must be a positive integer.');
        }

        if ($nodeChannelTimeout < 1) {
            throw new InvalidConfigException('Node channel timeout must be a positive integer.');
        }

        $indexedNodes = $this->resolveClusterNodes(
            $mainPort,
            $passivePortRange,
            $tls,
            $nodeId,
            $nodeChannelPort,
            $nodes,
            $sharedSecret
        );

        $this->mainPort = $mainPort;
        $this->passivePortRange = $passivePortRange;
        $this->tls = $tls;
        $this->nodeId = $nodeId;
        $this->nodeChannelPort = $nodeChannelPort;
        $this->nodes = $indexedNodes;
        $this->sharedSecret = $sharedSecret;
        $this->controlIdleTimeout = $controlIdleTimeout;
        $this->passiveListenerTimeout = $passiveListenerTimeout;
        $this->nodeChannelTimeout = $nodeChannelTimeout;
    }

    public function getMainPort(): int
    {
        return $this->mainPort;
    }

    public function getPassivePortRange(): PortRange
    {
        return $this->passivePortRange;
    }

    public function getTls(): ?TlsCertificate
    {
        return $this->tls;
    }

    public function isFtpsEnabled(): bool
    {
        return $this->tls !== null;
    }

    public function isClusteringEnabled(): bool
    {
        return $this->nodeId !== null;
    }

    public function getNodeId(): ?string
    {
        return $this->nodeId;
    }

    public function getNodeChannelPort(): ?int
    {
        return $this->nodeChannelPort;
    }

    public function getLocalNode(): ?ClusterNode
    {
        if ($this->nodeId === null) {
            return null;
        }

        return $this->nodes[$this->nodeId];
    }

    public function getNode(string $nodeId): ClusterNode
    {
        if (!\array_key_exists($nodeId, $this->nodes)) {
            throw new InvalidConfigException(\sprintf('Unknown node id "%s".', $nodeId));
        }

        return $this->nodes[$nodeId];
    }

    /**
     * @return array<string, ClusterNode>
     */
    public function getNodes(): array
    {
        return $this->nodes;
    }

    public function getSharedSecret(): ?string
    {
        return $this->sharedSecret;
    }

    public function getControlIdleTimeout(): int
    {
        return $this->controlIdleTimeout;
    }

    public function getPassiveListenerTimeout(): int
    {
        return $this->passiveListenerTimeout;
    }

    public function getNodeChannelTimeout(): int
    {
        return $this->nodeChannelTimeout;
    }

    private function assertPort(int $port, string $label): void
    {
        if ($port < 1 || $port > 65535) {
            throw new InvalidConfigException(\sprintf('%s must be between 1 and 65535, got %d.', $label, $port));
        }
    }

    private function assertPortNotInRange(int $port, PortRange $range, string $label): void
    {
        if ($range->contains($port)) {
            throw new InvalidConfigException(\sprintf('%s (%d) must not fall inside the passive port range.', $label, $port));
        }
    }

    /**
     * Validates the cluster-related arguments as an all-or-nothing group
     * and returns the indexed node list (empty when clustering is not
     * enabled).
     *
     * @param ClusterNode[] $nodes
     * @return array<string, ClusterNode>
     */
    private function resolveClusterNodes(
        int $mainPort,
        PortRange $passivePortRange,
        ?TlsCertificate $tls,
        ?string $nodeId,
        ?int $nodeChannelPort,
        array $nodes,
        ?string $sharedSecret
    ): array {
        $clusteringRequested = $nodeId !== null || $nodeChannelPort !== null || \count($nodes) > 0 || $sharedSecret !== null;

        if (!$clusteringRequested) {
            return [];
        }

        if ($nodeId === null || $nodeId === '') {
            throw new InvalidConfigException('Node id is required to enable multi-node clustering.');
        }

        if ($nodeChannelPort === null) {
            throw new InvalidConfigException('Node channel port is required to enable multi-node clustering.');
        }

        if ($sharedSecret === null || $sharedSecret === '') {
            throw new InvalidConfigException('Shared secret is required to enable multi-node clustering.');
        }

        if ($tls === null) {
            throw new InvalidConfigException('A TLS certificate is required to enable multi-node clustering.');
        }

        $this->assertPort($nodeChannelPort, 'Node channel port');
        $this->assertPortNotInRange($nodeChannelPort, $passivePortRange, 'Node channel port');

        if ($mainPort === $nodeChannelPort) {
            throw new InvalidConfigException('Main port and node channel port must be different.');
        }

        $indexedNodes = $this->indexNodes($nodes);

        if (!\array_key_exists($nodeId, $indexedNodes)) {
            throw new InvalidConfigException(\sprintf('Node id "%s" was not found in the provided node list.', $nodeId));
        }

        return $indexedNodes;
    }

    /**
     * @param ClusterNode[] $nodes
     * @return array<string, ClusterNode>
     */
    private function indexNodes(array $nodes): array
    {
        if (\count($nodes) === 0) {
            throw new InvalidConfigException('At least one cluster node must be provided.');
        }

        $indexed = [];

        foreach ($nodes as $node) {
            if (!$node instanceof ClusterNode) {
                throw new InvalidConfigException('Every node must be an instance of ClusterNode.');
            }

            if (\array_key_exists($node->getId(), $indexed)) {
                throw new InvalidConfigException(\sprintf('Duplicate node id "%s".', $node->getId()));
            }

            $indexed[$node->getId()] = $node;
        }

        return $indexed;
    }
}