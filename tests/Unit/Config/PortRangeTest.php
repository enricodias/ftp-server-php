<?php

namespace enricodias\FtpServer\Tests\Unit\Config;

use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Exception\InvalidConfigException;
use PHPUnit\Framework\TestCase;

final class PortRangeTest extends TestCase
{
    public function testItStoresMinAndMax(): void
    {
        $range = new PortRange(50000, 50100);

        $this->assertSame(50000, $range->getMin());
        $this->assertSame(50100, $range->getMax());
    }

    /**
     * @dataProvider containsProvider
     */
    public function testContains(int $port, bool $expected): void
    {
        $range = new PortRange(50000, 50100);

        $this->assertSame($expected, $range->contains($port));
    }

    public function containsProvider(): array
    {
        return [
            'below range' => [49999, false],
            'lower bound' => [50000, true],
            'inside range' => [50050, true],
            'upper bound' => [50100, true],
            'above range' => [50101, false],
        ];
    }

    /**
     * @dataProvider invalidRangeProvider
     */
    public function testItRejectsInvalidRanges(int $min, int $max): void
    {
        $this->expectException(InvalidConfigException::class);

        new PortRange($min, $max);
    }

    public function invalidRangeProvider(): array
    {
        return [
            'min below 1' => [0, 100],
            'max above 65535' => [100, 65536],
            'min above max' => [200, 100],
        ];
    }
}
