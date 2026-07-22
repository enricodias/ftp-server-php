<?php

namespace enricodias\FtpServer\Config;

use enricodias\FtpServer\Exception\InvalidConfigException;

final class PortRange
{
    /**
     * @var int
     */
    private $min;

    /**
     * @var int
     */
    private $max;

    public function __construct(int $min, int $max)
    {
        if ($min < 1 || $min > 65535) {
            throw new InvalidConfigException(\sprintf('Passive port range minimum must be between 1 and 65535, got %d.', $min));
        }

        if ($max < 1 || $max > 65535) {
            throw new InvalidConfigException(\sprintf('Passive port range maximum must be between 1 and 65535, got %d.', $max));
        }

        if ($min > $max) {
            throw new InvalidConfigException(\sprintf('Passive port range minimum (%d) must not exceed the maximum (%d).', $min, $max));
        }

        $this->min = $min;
        $this->max = $max;
    }

    public function getMin(): int
    {
        return $this->min;
    }

    public function getMax(): int
    {
        return $this->max;
    }

    public function contains(int $port): bool
    {
        return $port >= $this->min && $port <= $this->max;
    }
}
