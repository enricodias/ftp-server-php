<?php

namespace enricodias\FtpServer\Protocol;

interface CommandHandlerInterface
{
    /**
     * @return string[]
     */
    public function getVerbs(): array;

    public function handle(Command $command, Session $session): Reply;
}
