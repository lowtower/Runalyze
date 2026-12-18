<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[Group('default')]
final class TestBootstrapTest extends TestCase
{
    public function testFullBootstrapDoesNotBootTheKernelAndIsolatesTheCachePerRun(): void
    {
        $script = <<<'PHP'
            require 'tests/bootstrap.php';

            if (class_exists(App\Kernel::class, false)) {
                throw new RuntimeException('The PHPUnit bootstrap loaded the application kernel.');
            }

            $directory = getenv('RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY');
            if ($directory === false || ! is_dir($directory)) {
                throw new RuntimeException('The test cache directory was not created.');
            }

            $child = new Symfony\Component\Process\Process([
                PHP_BINARY, '-r', 'echo getenv("RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY");',
            ]);
            $child->mustRun();

            if ($child->getOutput() !== $directory) {
                throw new RuntimeException('The subprocess did not inherit the test cache directory.');
            }

            echo $directory;
            PHP;

        $first = $this->runBootstrap($script);
        $second = $this->runBootstrap($script);

        $this->assertNotSame($first, $second);
        $this->assertDirectoryDoesNotExist($first);
        $this->assertDirectoryDoesNotExist($second);
    }

    private function runBootstrap(string $script): string
    {
        $process = new Process([PHP_BINARY, '-r', $script], dirname(__DIR__, 2), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
        ]);
        $process->mustRun();

        return $process->getOutput();
    }
}
