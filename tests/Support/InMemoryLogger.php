<?php

namespace enricodias\FtpServer\Tests\Support;

use Psr\Log\AbstractLogger;

final class InMemoryLogger extends AbstractLogger
{
    /**
     * @var array<int, array{level: string, message: string, context: array}>
     */
    private $records = [];

    public function log($level, $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * @return array<int, array{level: string, message: string, context: array}>
     */
    public function records(): array
    {
        return $this->records;
    }

    /**
     * @return array<int, array{level: string, message: string, context: array}>
     */
    public function recordsContaining(string $needle): array
    {
        return \array_values(\array_filter($this->records, function (array $record) use ($needle): bool {
            return \strpos($record['message'], $needle) !== false;
        }));
    }
}
