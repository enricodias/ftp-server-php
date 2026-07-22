<?php

namespace enricodias\FtpServer\Protocol;

final class CommandProcessor
{
    /**
     * @var array<string, CommandHandlerInterface>
     */
    private $handlers = [];

    /**
     * @param CommandHandlerInterface[] $handlers
     */
    public function __construct(array $handlers)
    {
        foreach ($handlers as $handler) {
            foreach ($handler->getVerbs() as $verb) {
                $this->handlers[$verb] = $handler;
            }
        }
    }

    public function process(string $line, Session $session): Reply
    {
        $command = Command::parse($line);

        if (!\array_key_exists($command->getVerb(), $this->handlers)) {
            return Reply::single(502, \sprintf('Command "%s" not implemented.', $command->getVerb()));
        }

        return $this->handlers[$command->getVerb()]->handle($command, $session);
    }
}
