<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Smoke;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[Group('requiresKernel')]
final class TwigConfigurationSmokeTest extends KernelTestCase
{
    public function testLocalesGlobalMatchesConfiguredParameter(): void
    {
        self::bootKernel();

        $twig = self::getContainer()->get(Environment::class);
        $this->assertInstanceOf(Environment::class, $twig);

        $locales = self::getContainer()->getParameter('locales');
        $this->assertNotEmpty($locales);
        $this->assertSame($locales, $twig->getGlobals()['locales']);
    }

    public function testAttributeExtensionsAreAvailableThroughAutoconfiguration(): void
    {
        self::bootKernel();

        $twig = self::getContainer()->get(Environment::class);
        $this->assertInstanceOf(Environment::class, $twig);

        foreach (['automaticReloadCommand', 'configVar', 'config', 'unitSystem', 'value', 'distance', 'elevation', 'strideLength', 'energy', 'heartRate', 'heartRatePercentMaximum', 'heartRateComparison', 'pace', 'paceComparison', 'temperature', 'weight', 'vo2max', 'vo2maxFor', 'chart_unit'] as $name) {
            $this->assertInstanceOf(TwigFunction::class, $twig->getFunction($name), $name);
        }

        foreach (['info', 'error', 'warning', 'okay', 'nbsp', 'nonbsp', 'duration', 'filesize', 'md5'] as $name) {
            $this->assertInstanceOf(TwigFilter::class, $twig->getFilter($name), $name);
        }

        $this->assertSame('1:05', $twig->createTemplate('{{ 65|duration }}')->render());
    }
}
