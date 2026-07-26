<?php

namespace enricodias\FtpServer\Exception;

/**
 * Thrown when a message received over the node coordination channel is
 * malformed or missing required fields.
 */
final class InvalidNodeMessageException extends \RuntimeException
{
}
