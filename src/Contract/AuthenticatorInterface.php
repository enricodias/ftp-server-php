<?php

namespace enricodias\FtpServer\Contract;

interface AuthenticatorInterface
{
    public function authenticate(string $username, string $password): AuthResultInterface;
}
