<?php

namespace enricodias\FtpServer\Protocol;

final class Command
{
    /**
     * @var string
     */
    private $verb;

    /**
     * @var string
     */
    private $argument;

    private function __construct(string $verb, string $argument)
    {
        $this->verb = $verb;
        $this->argument = $argument;
    }

    public static function parse(string $line): self
    {
        $line = \rtrim($line, "\r\n");
        $spacePosition = \strpos($line, ' ');

        if ($spacePosition === false) {
            return new self(\strtoupper($line), '');
        }

        $verb = \strtoupper(\substr($line, 0, $spacePosition));
        $argument = \substr($line, $spacePosition + 1);

        return new self($verb, $argument);
    }

    public function getVerb(): string
    {
        return $this->verb;
    }

    public function getArgument(): string
    {
        return $this->argument;
    }

    public function hasArgument(): bool
    {
        return $this->argument !== '';
    }
}
