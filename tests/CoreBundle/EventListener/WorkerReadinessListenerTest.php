<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EventListener;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\EventListener\WorkerReadinessListener;

#[Group('default')]
final class WorkerReadinessListenerTest extends TestCase
{
    public function testRecordsCurrentProcessOnlyOnce(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'worker-ready-');
        self::assertIsString($path);

        try {
            $listener = new WorkerReadinessListener($path);
            self::assertSame('', file_get_contents($path));
            $listener->markReady();
            self::assertSame((string) getmypid(), file_get_contents($path));

            unlink($path);
            $listener->markReady();
            self::assertFileDoesNotExist($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
