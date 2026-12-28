<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[Group('default')]
final class TestBootstrapTest extends TestCase
{
    public function testFullBootstrapDoesNotBootTheKernel(): void
    {
        $script = <<<'PHP'
            require 'tests/bootstrap.php';

            echo class_exists(App\Kernel::class, false) ? 'loaded' : 'not loaded';
            PHP;

        $process = new Process([PHP_BINARY, '-r', $script], dirname(__DIR__, 2), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
        ]);
        $process->mustRun();

        $this->assertSame('not loaded', $process->getOutput());
    }
}
