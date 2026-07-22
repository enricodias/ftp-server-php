<?php

namespace enricodias\FtpServer\Contract;

interface FileLocatorInterface
{
    public function locate(UserInterface $user, string $path): NodeLocationInterface;
}
