<?php

namespace enricodias\FtpServer\Connection;

final class AddressHelper
{
    /**
     * Extracts the bare host from a React connection address string
     * ("tcp://203.0.113.10:21" -> "203.0.113.10"). Falls back to "127.0.0.1"
     * when the address is unavailable. IPv6 is not handled, passive mode is
     * IPv4-only.
     */
    public static function extractHost(?string $address): string
    {
        if ($address === null) {
            return '127.0.0.1';
        }

        $withoutScheme = \preg_replace('#^[a-z]+://#', '', $address);
        $lastColon = \strrpos($withoutScheme, ':');

        if ($lastColon === false) {
            return $withoutScheme;
        }

        return \substr($withoutScheme, 0, $lastColon);
    }
}
