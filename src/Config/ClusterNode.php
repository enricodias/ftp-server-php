<?php

namespace enricodias\FtpServer\Config;

use enricodias\FtpServer\Exception\InvalidConfigException;

final class ClusterNode
{
    /**
     * @var string
     */
    private $id;

    /**
     * @var string
     */
    private $ip;

    public function __construct(string $id, string $ip)
    {
        if ($id === '') {
            throw new InvalidConfigException('Node id must not be empty.');
        }

        if (\filter_var($ip, \FILTER_VALIDATE_IP) === false) {
            throw new InvalidConfigException(\sprintf('Node "%s" has an invalid IP address: "%s".', $id, $ip));
        }

        $this->id = $id;
        $this->ip = $ip;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getIp(): string
    {
        return $this->ip;
    }
}
