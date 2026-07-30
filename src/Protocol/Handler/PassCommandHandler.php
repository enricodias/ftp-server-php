<?php

namespace enricodias\FtpServer\Protocol\Handler;

use enricodias\FtpServer\Contract\AuthenticatorInterface;
use enricodias\FtpServer\Node\NodePreferenceCache;
use enricodias\FtpServer\Protocol\Command;
use enricodias\FtpServer\Protocol\CommandHandlerInterface;
use enricodias\FtpServer\Protocol\Reply;
use enricodias\FtpServer\Protocol\Session;

final class PassCommandHandler implements CommandHandlerInterface
{
    /**
     * @var AuthenticatorInterface
     */
    private $authenticator;

    /**
     * @var NodePreferenceCache
     */
    private $nodePreferenceCache;

    public function __construct(AuthenticatorInterface $authenticator, NodePreferenceCache $nodePreferenceCache)
    {
        $this->authenticator = $authenticator;
        $this->nodePreferenceCache = $nodePreferenceCache;
    }

    public function getVerbs(): array
    {
        return ['PASS'];
    }

    public function handle(Command $command, Session $session): Reply
    {
        $username = $session->getPendingUsername();

        if ($username === null) {
            return Reply::single(503, 'Login with USER first.');
        }

        $result = $this->authenticator->authenticate($username, $command->getArgument());

        if (!$result->isAuthenticated()) {
            $session->failLogin();

            return Reply::single(530, 'Login incorrect.');
        }

        $session->completeLogin($result->getUser(), $result->shouldValidateClientIp());
        $this->nodePreferenceCache->seedIfUnknown($result->getUser()->getIdentifier(), $result->getPreferredNodeId());

        return Reply::single(230, 'User logged in.');
    }
}
