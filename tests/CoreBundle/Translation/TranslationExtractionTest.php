<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Translation;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class TranslationExtractionTest extends TestCase
{
    public function testExtractsMessagesFromAllApplicationSourceDirectories(): void
    {
        $process = new Process([
            PHP_BINARY,
            'bin/console',
            'translation:extract',
            'zz',
            '--dump-messages',
            '--domain=messages',
            '--env=test',
            '--no-ansi',
            '--no-interaction',
        ], dirname(__DIR__, 3), timeout: 180);

        $process->mustRun();

        $output = $process->getOutput();

        $this->assertStringContainsString('Your RUNALYZE backup is ready', $output);
        $this->assertStringContainsString('Unit system for distances', $output);
        $this->assertStringContainsString('%count% day of running since %date%|%count% days of running since %date%', $output);
        $this->assertStringContainsString('Minimum number of days to show a streak (0 for always)', $output);
        $this->assertStringContainsString('Unsubscribe failure', $output);

        foreach ([
            'Active',
            'Rest',
            'Warmup',
            'Cooldown',
            'Recovery',
            'Interval',
            'Other',
            'Unknown',
            'month',
            'months',
            'Single choice',
            'Multiple choice',
            'by distance',
            'by time',
            'by elevation',
            'by energy',
            'by trimp',
            'by number',
            'All',
        ] as $message) {
            $this->assertStringContainsString(' * ' . $message . "\n", $output);
        }
    }
}
