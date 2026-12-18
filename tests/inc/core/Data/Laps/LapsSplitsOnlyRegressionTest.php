<?php

declare(strict_types=1);

namespace Runalyze\Data\Laps;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Model\Activity\Splits;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;

/**
 * Regression test for Lap objects created from splits-only data
 * (i.e. without any Trackdata\Entity)
 */
#[Group('default')]
final class LapsSplitsOnlyRegressionTest extends \PHPUnit\Framework\TestCase
{
    protected Laps $Laps;

    protected function setUp(): void
    {
        $translator = new FakeTranslator();
        $this->Laps = new Laps($translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
    }

    private function createSingleSplit(): Splits\Entity
    {
        $Splits = new Splits\Entity();
        $Splits->add(new Splits\Split(1.0, 300, false));

        return $Splits;
    }

    public function testEmptyLapsCollectionHasNoObjects(): void
    {
        $this->assertSame(0, $this->Laps->num());
        $this->assertSame([], $this->Laps->objects());
        $this->assertFalse($this->Laps->hasMoreThanActiveOrRestLaps());
    }

    #[DataProvider('invalidIndices')]
    public function testInvalidLapIndicesAreRejected(int $numberOfLaps, int $index): void
    {
        if ($numberOfLaps > 0) {
            $this->Laps->readFrom($this->createSingleSplit());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Index out of bounds.');

        $this->Laps->at($index);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidIndices(): iterable
    {
        yield 'empty collection' => [0, 0];
        yield 'negative index' => [1, -1];
        yield 'one past last index' => [1, 1];
        yield 'larger index' => [1, 2];
    }

    public function testLapFromSplitsOnlyReportsNoTrackValuesInsteadOfCrashing(): void
    {
        $this->Laps->readFrom($this->createSingleSplit());

        $this->assertSame(1, $this->Laps->num());

        $Lap = $this->Laps->at(0);

        $this->assertFalse($Lap->hasTrackValues());
        $this->assertFalse($Lap->hasHR());
        $this->assertSame(300, $Lap->paceInSecondsPerKilometer());
    }

    public function testComputedAndRecordedLapsUseInjectedSettings(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
                'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
                'data.HF_MAX' => '200',
                'data.HF_REST' => '50',
            ]);
            $settings = new AccountActivityViewSettings($configuration);
            $recorded = new Laps($translator, $settings);
            $recorded->readFrom($this->createSingleSplit());

            $computed = new Laps($translator, $settings);
            $computed->calculateFrom([1.0], new Trackdata([
                Trackdata::TIME => [0, 150, 300],
                Trackdata::DISTANCE => [0.0, 0.5, 1.0],
                Trackdata::HEARTRATE => [150, 150, 150],
            ], $translator));

            $this->assertSame($settings, $recorded->viewSettings());
            $this->assertSame($settings, $computed->viewSettings());
            $this->assertSame('mi', $recorded->at(0)->distance()->unit());
            $this->assertSame($recorded->at(0)->distance()->string(), $computed->at(0)->distance()->string());
            $this->assertSame(300, $computed->at(0)->paceInSecondsPerKilometer());
            $this->assertSame('67&nbsp;%', $computed->at(0)->HRavg()->string());
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testExplicitLapSettingsDoNotRequireRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
                'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
                'data.HF_MAX' => '200',
                'data.HF_REST' => '50',
            ]);
            $lap = new Lap(300.0, 1.0, $translator, new AccountActivityViewSettings($configuration));
            $lap->setTrackDistance(2.0);
            $lap->setHR(150.0, 170.0);

            $this->assertSame('mi', $lap->distance()->unit());
            $this->assertSame('mi', $lap->trackDistance()->unit());
            $this->assertSame('67&nbsp;%', $lap->HRavg()->string());
            $this->assertSame('80&nbsp;%', $lap->HRmax()->string());
            $this->assertTrue($lap->isActive());
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testPacePreservesRoundingAndMissingDistance(): void
    {
        $translator = new FakeTranslator();
        $settings = $this->Laps->viewSettings();

        $this->assertSame(301, new Lap(300.5, 1.0, translator: $translator, settings: $settings)->paceInSecondsPerKilometer());
        $this->assertSame(0, new Lap(0.0, 1.0, translator: $translator, settings: $settings)->paceInSecondsPerKilometer());
        $this->assertNull(new Lap(300.0, 0.0, translator: $translator, settings: $settings)->paceInSecondsPerKilometer());
    }

    public function testTrackDurationOnSplitsOnlyLapThrowsRuntimeException(): void
    {
        $this->Laps->readFrom($this->createSingleSplit());

        $this->expectException(\RuntimeException::class);

        $this->Laps->at(0)
            ->trackDuration();
    }

    public function testTrackDistanceOnSplitsOnlyLapThrowsRuntimeException(): void
    {
        $this->Laps->readFrom($this->createSingleSplit());

        $this->expectException(\RuntimeException::class);

        $this->Laps->at(0)
            ->trackDistance();
    }

    public function testHRavgOnSplitsOnlyLapThrowsRuntimeException(): void
    {
        $this->Laps->readFrom($this->createSingleSplit());

        $this->expectException(\RuntimeException::class);

        $this->Laps->at(0)
            ->HRavg();
    }

    public function testHRmaxOnSplitsOnlyLapThrowsRuntimeException(): void
    {
        $this->Laps->readFrom($this->createSingleSplit());

        $this->expectException(\RuntimeException::class);

        $this->Laps->at(0)
            ->HRmax();
    }

    public function testLapWithExplicitlySetTrackValuesAndHrReportsTrue(): void
    {
        $Lap = new Lap(300.0, 1.0, translator: new FakeTranslator(), settings: $this->Laps->viewSettings());
        $Lap->setTrackDuration(305.0);
        $Lap->setTrackDistance(1.02);
        $Lap->setHR(140.0, 165.0);

        $this->assertTrue($Lap->hasTrackValues());
        $this->assertTrue($Lap->hasHR());

        $this->assertEqualsWithDelta(305.0, $Lap->trackDuration()->seconds(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.02, $Lap->trackDistance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(140.0, $Lap->HRavg()->inBPM(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(165.0, $Lap->HRmax()->inBPM(), PHP_FLOAT_EPSILON);
    }
}
