<?php

namespace enricodias\FtpServer\Node;

/**
 * Server-wide (not per-session) memory of which node a given user's files
 * were most recently found on, keyed by user identifier. Seeded once per
 * user from AuthResultInterface::getPreferredNodeId() at login (only if
 * nothing is known yet, a fresh login's static hint should never override
 * what has actually been learned from real transfers), then kept
 * up to date after every real FileLocatorInterface::locate() call. Shared
 * across all of a user's simultaneous connections, since a user running
 * several parallel transfers benefits from what any one of them learns.
 *
 * A null value (whether seeded, learned, or simply absent) means "guess
 * local". All three are handled identically by the caller.
 */
final class NodePreferenceCache
{
    /**
     * @var array<string, string|null>
     */
    private $preferences = [];

    public function getPreferredNode(string $userIdentifier): ?string
    {
        if (!\array_key_exists($userIdentifier, $this->preferences)) {
            return null;
        }

        return $this->preferences[$userIdentifier];
    }

    /**
     * Only sets the preference if nothing is known yet for this user.
     */
    public function seedIfUnknown(string $userIdentifier, ?string $preferredNodeId): void
    {
        if (\array_key_exists($userIdentifier, $this->preferences)) {
            return;
        }

        $this->preferences[$userIdentifier] = $preferredNodeId;
    }

    /**
     * Unconditionally records what a real lookup actually found.
     */
    public function remember(string $userIdentifier, ?string $nodeId): void
    {
        $this->preferences[$userIdentifier] = $nodeId;
    }
}
