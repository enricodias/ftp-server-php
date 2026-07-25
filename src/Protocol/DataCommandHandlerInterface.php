<?php

namespace enricodias\FtpServer\Protocol;

use React\Promise\PromiseInterface;

interface DataCommandHandlerInterface
{
    /**
     * @return string[]
     */
    public function getVerbs(): array;

    /**
     * @param PromiseInterface $dataConnection Resolves with a React\Socket\ConnectionInterface once
     *                                         the client connects to the passive port, or rejects if
     *                                         the connection attempt fails or times out.
     * @param callable $sendReply function(Reply): void, used to send the 150 reply immediately and
     *                            the final 226/425/426/etc reply once the transfer concludes.
     */
    public function handle(Command $command, Session $session, int $restartOffset, PromiseInterface $dataConnection, callable $sendReply): void;
}
