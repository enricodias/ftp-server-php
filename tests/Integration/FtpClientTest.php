<?php

namespace enricodias\FtpServer\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class FtpClientTest extends TestCase
{
    private const HOST = '127.0.0.1';
    private const PORT = 21210;
    private const USERNAME = 'demo';
    private const PASSWORD = 'demo';
    private const READY_TIMEOUT_SECONDS = 10;

    /**
     * @var resource|null
     */
    private $process;

    /**
     * @var array<int, resource>
     */
    private $pipes = [];

    /**
     * @var string|null
     */
    private $logFile;

    protected function setUp(): void
    {
        if (!\extension_loaded('ftp')) {
            $this->markTestSkipped('The ftp extension is not available.');
        }

        try {
            $this->startFixtureProcess();
            $this->waitUntilReady();
        } catch (\Throwable $exception) {
            $this->stopFixtureProcess();

            throw $exception;
        }
    }

    protected function tearDown(): void
    {
        $this->stopFixtureProcess();
    }

    public function testARealFtpClientCanLoginNavigateAndManageFolders(): void
    {
        $connection = \ftp_connect(self::HOST, self::PORT, 5);
        $this->assertNotFalse($connection, 'Could not connect to the FTP server fixture.');

        $this->assertTrue(\ftp_login($connection, self::USERNAME, self::PASSWORD));
        $this->assertSame('/', \ftp_pwd($connection));

        $this->assertSame('/reports', \ftp_mkdir($connection, '/reports'));
        $this->assertTrue(\ftp_chdir($connection, '/reports'));
        $this->assertSame('/reports', \ftp_pwd($connection));

        $this->assertTrue(\ftp_cdup($connection));
        $this->assertSame('/', \ftp_pwd($connection));

        $this->assertTrue(\ftp_rename($connection, '/reports', '/reports-2024'));
        $this->assertTrue(\ftp_chdir($connection, '/reports-2024'));
        $this->assertTrue(\ftp_cdup($connection));
        $this->assertTrue(\ftp_rmdir($connection, '/reports-2024'));

        $this->assertSame('UNIX', \ftp_systype($connection));

        \ftp_close($connection);
    }

    private function startFixtureProcess(): void
    {
        $script = \dirname(__DIR__, 2) . '/examples/serve.php';
        $this->logFile = \tempnam(\sys_get_temp_dir(), 'ftp-server-fixture-');

        // "exec" replaces the wrapping shell with the PHP process instead of
        // forking it as a child, so the PID proc_open() returns is the real
        // PHP process. Without it, proc_terminate() only kills the shell
        // wrapper and leaves the actual server running as an orphan.
        $command = 'exec ' . \escapeshellarg(PHP_BINARY) . ' '
            . \escapeshellarg($script) . ' '
            . \escapeshellarg((string) self::PORT) . ' '
            . \escapeshellarg(self::USERNAME) . ' '
            . \escapeshellarg(self::PASSWORD);

        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', $this->logFile, 'w'],
            2 => ['file', $this->logFile, 'w'],
        ];

        $this->process = \proc_open($command, $descriptorSpec, $this->pipes, \dirname(__DIR__, 2));

        if ($this->process === false) {
            $this->fail('Failed to start the FTP server fixture process.');
        }
    }

    private function waitUntilReady(): void
    {
        $deadline = \microtime(true) + self::READY_TIMEOUT_SECONDS;

        while (\microtime(true) < $deadline) {
            $output = @\file_get_contents((string) $this->logFile);

            if ($output !== false && \strpos($output, 'READY') !== false) {
                return;
            }

            \usleep(20000);
        }

        $this->fail('The FTP server fixture process did not become ready in time.');
    }

    private function stopFixtureProcess(): void
    {
        foreach ($this->pipes as $pipe) {
            if (\is_resource($pipe)) {
                \fclose($pipe);
            }
        }

        $this->pipes = [];

        if ($this->process !== null) {
            \proc_terminate($this->process);
            \proc_close($this->process);
            $this->process = null;
        }

        if ($this->logFile !== null) {
            @\unlink($this->logFile);
            $this->logFile = null;
        }
    }
}