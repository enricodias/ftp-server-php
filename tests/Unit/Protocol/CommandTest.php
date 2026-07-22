<?php

namespace enricodias\FtpServer\Tests\Unit\Protocol;

use enricodias\FtpServer\Protocol\Command;
use PHPUnit\Framework\TestCase;

final class CommandTest extends TestCase
{
    public function testItParsesAVerbWithAnArgument(): void
    {
        $command = Command::parse("USER test\r\n");

        $this->assertSame('USER', $command->getVerb());
        $this->assertSame('test', $command->getArgument());
        $this->assertTrue($command->hasArgument());
    }

    public function testItParsesAVerbWithoutAnArgument(): void
    {
        $command = Command::parse("QUIT\r\n");

        $this->assertSame('QUIT', $command->getVerb());
        $this->assertSame('', $command->getArgument());
        $this->assertFalse($command->hasArgument());
    }

    public function testItUppercasesTheVerbButNotTheArgument(): void
    {
        $command = Command::parse('user test');

        $this->assertSame('USER', $command->getVerb());
        $this->assertSame('test', $command->getArgument());
    }

    public function testItPreservesSpacesWithinTheArgument(): void
    {
        $command = Command::parse('RNTO /some folder/new name.txt');

        $this->assertSame('RNTO', $command->getVerb());
        $this->assertSame('/some folder/new name.txt', $command->getArgument());
    }
}
