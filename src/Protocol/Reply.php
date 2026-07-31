<?php

namespace enricodias\FtpServer\Protocol;

final class Reply
{
    /**
     * @var int
     */
    private $code;

    /**
     * @var string[]
     */
    private $lines;

    /**
     * @var bool
     */
    private $closeConnection;

    /**
     * @var bool
     */
    private $startTls;

    private function __construct(int $code, array $lines, bool $closeConnection, bool $startTls = false)
    {
        $this->code = $code;
        $this->lines = $lines;
        $this->closeConnection = $closeConnection;
        $this->startTls = $startTls;
    }

    public static function single(int $code, string $text, bool $closeConnection = false, bool $startTls = false): self
    {
        return new self($code, [\sprintf('%d %s', $code, $text)], $closeConnection, $startTls);
    }

    /**
     * @param string[] $bodyLines
     */
    public static function multiline(int $code, string $firstLine, array $bodyLines, string $lastLine, bool $closeConnection = false): self
    {
        $lines = [\sprintf('%d-%s', $code, $firstLine)];

        foreach ($bodyLines as $bodyLine) {
            $lines[] = ' ' . $bodyLine;
        }

        $lines[] = \sprintf('%d %s', $code, $lastLine);

        return new self($code, $lines, $closeConnection);
    }

    public function getCode(): int
    {
        return $this->code;
    }

    /**
     * @return string[]
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    public function shouldCloseConnection(): bool
    {
        return $this->closeConnection;
    }

    public function shouldStartTls(): bool
    {
        return $this->startTls;
    }

    public function __toString(): string
    {
        return \implode("\r\n", $this->lines) . "\r\n";
    }
}
