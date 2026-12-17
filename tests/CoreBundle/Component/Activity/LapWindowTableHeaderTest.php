<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowTable;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Data\Laps\Laps;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\MeterPerSecond;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\DomCrawler\Crawler;

#[CoversClass(LapWindowTable::class)]
#[Group('default')]
final class LapWindowTableHeaderTest extends TestCase
{
    /**
     * Creates a LapWindowTable instance with a given pace unit, without
     * requiring a fully populated Laps object.
     */
    private function createTable(AbstractPaceUnit $paceUnit, int $sportProfileEnum = SportProfile::RUNNING, bool $showIntensity = false): LapWindowTable
    {
        $translator = new FakeTranslator();
        $laps = $this->createStub(Laps::class);
        $laps->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
        $laps->method('hasMoreThanActiveOrRestLaps')
            ->willReturn($showIntensity);
        $laps->method('objects')
            ->willReturn([]);
        $laps->method('num')
            ->willReturn(0);

        return new LapWindowTable($laps, new Duration(0), 0.0, $paceUnit, $sportProfileEnum, translator: $translator);
    }

    /**
     * Invokes the protected tableHeader() method via reflection.
     */
    private function renderHeader(LapWindowTable $table): string
    {
        $method = new ReflectionMethod(LapWindowTable::class, 'tableHeader');

        return $method->invoke($table);
    }

    public function testMixedLapsUseDeclarativeVisibilityControl(): void
    {
        $table = $this->createTable(new SecondsPerKilometer());
        new ReflectionProperty(LapWindowTable::class, 'IndexActive')->setValue($table, 2);
        new ReflectionProperty(LapWindowTable::class, 'IndexResting')->setValue($table, 2);
        $markup = (string) new ReflectionMethod(LapWindowTable::class, 'checkboxToToggleInactiveSplits')->invoke($table);

        $this->assertStringContainsString('data-runalyze-visibility-target="#rounds-info-window tr.unimportant" checked', $markup);
        $this->assertStringNotContainsString('<script', $markup);
    }

    public function testHeadersUseDeclarativeSortingOptions(): void
    {
        $header = $this->renderHeader($this->createTable(new SecondsPerKilometer(), showIntensity: true));
        $crawler = new Crawler($header);

        $this->assertSame(
            ['order', 'type', 'distance', 'resulttime', 'distance', 'resulttime', 'false'],
            $crawler->filter('th[data-sorter]')->extract(['data-sorter'])
        );
        $this->assertCount(0, $crawler->filter('th[class*="{sorter:"]'));
    }

    public function testHeaderShowsPaceLabelForTimeFormatUnit(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $header = $this->renderHeader($this->createTable(new SecondsPerKilometer()));

            $this->assertStringContainsString('>Pace<', $header);
            $this->assertStringNotContainsString('>Speed<', $header);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testHeaderShowsSpeedLabelForKmPerHourUnit(): void
    {
        $header = $this->renderHeader(
            $this->createTable(new KilometerPerHour(), SportProfile::CYCLING)
        );

        $this->assertStringContainsString('>Speed<', $header);
        $this->assertStringNotContainsString('>Pace<', $header);
    }

    public function testHeaderShowsSpeedLabelForMeterPerSecondUnit(): void
    {
        $header = $this->renderHeader(
            $this->createTable(new MeterPerSecond(), SportProfile::SWIMMING)
        );

        $this->assertStringContainsString('>Speed<', $header);
        $this->assertStringNotContainsString('>Pace<', $header);
    }

    public function testHeaderDoesNotShowPaceForBikingActivityWithKmPerHour(): void
    {
        $table = $this->createTable(new KilometerPerHour(), SportProfile::CYCLING);
        $header = $this->renderHeader($table);

        $this->assertStringNotContainsString(
            '>Pace<',
            $header,
            'Header must not display "Pace" for a speed-based unit (km/h) such as cycling activities.'
        );
    }

    public function testHeaderLabelIsIndependentOfEmptyPaceValue(): void
    {
        $header = $this->renderHeader($this->createTable(new KilometerPerHour(), SportProfile::CYCLING));

        $this->assertStringContainsString('>Speed<', $header);
    }
}
