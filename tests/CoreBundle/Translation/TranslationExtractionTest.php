<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Translation;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class TranslationExtractionTest extends KernelTestCase
{
    public function testExtractsMessagesFromAllApplicationSourceDirectories(): void
    {
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find('translation:extract'));
        $tester->execute([
            'locale' => 'zz',
            '--dump-messages' => true,
            '--domain' => 'messages',
        ]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        $this->assertStringContainsString('Your RUNALYZE backup is ready', $output);
        $this->assertStringContainsString('Unit system for distances', $output);
        $this->assertStringContainsString('%count% day of running since %date%|%count% days of running since %date%', $output);
        $this->assertStringContainsString('Minimum number of days to show a streak (0 for always)', $output);
        $this->assertStringContainsString('Unsubscribe failure', $output);
    }
}
