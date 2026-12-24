<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EventListener;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\EventListener\WorkerReadinessListener;
use RuntimeException;

#[Group('default')]
final class WorkerReadinessListenerTest extends TestCase
{
    public function testRecordsCurrentProcessOnlyOnce(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'worker-ready-');
        $this->assertIsString($path);

        try {
            $listener = new WorkerReadinessListener($path);
            $this->assertSame('', file_get_contents($path));
            $listener->markReady();
            $this->assertSame((string) getmypid(), file_get_contents($path));

            unlink($path);
            $listener->markReady();
            $this->assertFileDoesNotExist($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testDoesNothingWithoutAMarkerPath(): void
    {
        $this->expectNotToPerformAssertions();

        new WorkerReadinessListener('')->markReady();
    }

    public function testRejectsAMarkerPathThatCannotBeWritten(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot write Messenger worker readiness marker.');

        @new WorkerReadinessListener(sys_get_temp_dir() . '/missing-' . bin2hex(random_bytes(8)) . '/marker')->markReady();
    }
}
