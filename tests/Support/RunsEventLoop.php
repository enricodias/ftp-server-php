<?php

namespace enricodias\FtpServer\Tests\Support;

use React\EventLoop\Loop;

/**
 * Runs the event loop until it stops itself (a test's own promise chain
 * calling Loop::get()->stop() once whatever it was waiting for finishes),
 * with a generous backstop timer so a genuinely stuck test fails instead
 * of hanging forever.
 *
 * The backstop defaults to 30 seconds, well above what any of these tests
 * need under normal execution. It needs this because tools like Xdebug's
 * coverage mode can slow real socket/TLS operations down enough that a
 * tighter backstop (a couple of seconds) fires before a perfectly healthy
 * test finishes.
 * 
 * This backstop must stay larger than any *production* timeout a test's own
 * Config might trigger (e.g. Config::getPassiveListenerTimeout(), which
 * defaults to 30s). Loop::get() is a single, process-wide singleton shared
 * by every test method in the same PHPUnit run, not reset between tests.
 * A timer that outlives this backstop stays queued and can fire in the middle
 * of a *later*, unrelated test, corrupting that test's own timing/state.
 */
trait RunsEventLoop
{
    private function runLoopWithTimeout(float $seconds = 30.0): void
    {
        Loop::get()->addTimer($seconds, function (): void {
            Loop::get()->stop();
        });

        Loop::get()->run();
    }
}
