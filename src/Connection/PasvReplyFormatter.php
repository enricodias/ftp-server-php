<?php

namespace enricodias\FtpServer\Connection;

final class PasvReplyFormatter
{
    public static function format(string $host, int $port): string
    {
        $octets = \explode('.', $host);
        $p1 = \intdiv($port, 256);
        $p2 = $port % 256;

        return \sprintf(
            'Entering Passive Mode (%s,%s,%s,%s,%d,%d).',
            $octets[0],
            $octets[1],
            $octets[2],
            $octets[3],
            $p1,
            $p2
        );
    }
}
