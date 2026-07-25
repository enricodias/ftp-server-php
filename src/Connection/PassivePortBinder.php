<?php

namespace enricodias\FtpServer\Connection;

use enricodias\FtpServer\Config\PortRange;
use React\Socket\TcpServer;

final class PassivePortBinder
{
    public static function bind(PortRange $range): TcpServer
    {
        $min = $range->getMin();
        $max = $range->getMax();
        $size = $max - $min + 1;
        $start = \random_int($min, $max);

        for ($i = 0; $i < $size; $i++) {
            $port = $min + (($start - $min + $i) % $size);

            try {
                return new TcpServer('0.0.0.0:' . $port);
            } catch (\Throwable $exception) {
                continue;
            }
        }

        throw new \RuntimeException('No available port in the configured passive port range.');
    }
}
