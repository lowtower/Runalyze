<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Laps;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LapsTest extends TestCase
{
    private Laps $Laps;

    protected function setUp(): void
    {
        $translator = new FakeTranslator();
        $this->Laps = new Laps($translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
    }

    private function createSingleSplit(): RoundCollection
    {
        $Splits = new RoundCollection();
        $Splits->add(new Round(1.0, 300, false));

        return $Splits;
    }

    public function testEmptyLapsCollectionHasNoObjects(): void
    {
        $this->assertSame(0, $this->Laps->num());
        $this->assertSame([], $this->Laps->objects());
        $this->assertFalse($this->Laps->hasMoreThanActiveOrRestLaps());
    }

    public function testRecordedSplitsKeepTheirIntensity(): void
    {
        $splits = new RoundCollection();
        $splits->add(new Round(3.0, 1000, false));
        $splits->add(new Round(0.4, 72, true));

        $this->Laps->readFrom($splits);

        $this->assertFalse($this->Laps->hasMoreThanActiveOrRestLaps());
        $this->assertSame(
            [[1000.0, 3.0, LapIntensity::Rest, false], [72.0, 0.4, LapIntensity::Active, true]],
            array_map(
                static fn (Lap $lap): array => [$lap->duration()->seconds(), $lap->distance()->kilometer(), $lap->getMode(), $lap->isActive()],
                $this->Laps->objects()
            )
        );
    }

    public function testLapsOfAWorkoutHaveMoreThanActiveOrRestLaps(): void
    {
        $this->Laps->readFrom(RoundCollection::fromString('W2.000|11:40-0.400|1:12'));

        $this->assertTrue($this->Laps->hasMoreThanActiveOrRestLaps());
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
        $computed->calculateFrom([1.0], new TrackSeries([
            TrackSeries::TIME => [0, 150, 300],
            TrackSeries::DISTANCE => [0.0, 0.5, 1.0],
            TrackSeries::HEARTRATE => [150, 150, 150],
        ]));

        $this->assertSame($settings, $recorded->viewSettings());
        $this->assertSame($settings, $computed->viewSettings());
        $this->assertSame('mi', $recorded->at(0)->distance()->unit());
        $this->assertSame($recorded->at(0)->distance()->string(), $computed->at(0)->distance()->string());
        $this->assertSame(300, $computed->at(0)->paceInSecondsPerKilometer());
        $this->assertSame("67\u{A0}%", $computed->at(0)->HRavg()->string());
    }

    public function testExplicitLapSettings(): void
    {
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
        $this->assertSame("67\u{A0}%", $lap->HRavg()->string());
        $this->assertSame("80\u{A0}%", $lap->HRmax()->string());
        $this->assertTrue($lap->isActive());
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
