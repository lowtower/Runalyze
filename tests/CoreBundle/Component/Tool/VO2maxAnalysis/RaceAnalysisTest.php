<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\VO2maxAnalysis;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\VO2maxAnalysis\RaceAnalysis;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
final class RaceAnalysisTest extends TestCase
{
    private function createActivityMock(): Training&\PHPUnit\Framework\MockObject\MockObject
    {
        return $this->createMock(Training::class);
    }

    public function testGetNameDelegatesToActivityTitle(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getTitle')
            ->willReturn('Sunday Long Run');

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame('Sunday Long Run', $race->getName());
    }

    public function testGetVO2maxByTimeDelegatesToActivity(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2maxByTime')
            ->willReturn(55.5);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertEqualsWithDelta(55.5, $race->getVO2maxByTime(), PHP_FLOAT_EPSILON);
    }

    public function testGetHeartRateInBpmDelegatesToActivity(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getPulseAvg')
            ->willReturn(165);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame(165, $race->getHeartRateInBpm());
    }

    public function testGetVO2maxByHeartRateDelegatesToActivity(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(48.2);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertEqualsWithDelta(48.2, $race->getVO2maxByHeartRate(), PHP_FLOAT_EPSILON);
    }

    public function testGetVO2maxByShapeReturnsConstructorValue(): void
    {
        $race = new RaceAnalysis($this->createActivityMock(), 1.0, 52.3, new FakeTranslator());

        $this->assertEqualsWithDelta(52.3, $race->getVO2maxByShape(), PHP_FLOAT_EPSILON);
    }

    public function testGetVO2maxByHeartRateAfterCorrectionMultipliesFactorWithActivityValue(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(50.0);

        $race = new RaceAnalysis($activity, 1.1, 50.0, new FakeTranslator());

        $this->assertEqualsWithDelta(55.0, $race->getVO2maxByHeartRateAfterCorrection(), 0.0000001);
    }

    public function testGetVO2maxByHeartRateAfterCorrectionWithFactorOfOneReturnsUnchangedValue(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(50.0);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertEqualsWithDelta(50.0, $race->getVO2maxByHeartRateAfterCorrection(), PHP_FLOAT_EPSILON);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideDurationsAndExpectedStrings')]
    public function testGetDurationFormatsUsingTotalHoursNeverWrappingToDays(int $seconds, string $expected): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getS')
            ->willReturn((float) $seconds);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame($expected, $race->getDuration());
    }

    /**
     * @return \Iterator<string, array<(int|string)>>
     */
    public static function provideDurationsAndExpectedStrings(): \Iterator
    {
        yield '1h 1m 1s' => [3661, '1:01:01'];
        yield 'under a minute' => [59, '0:00:59'];
        yield 'exactly one hour' => [3600, '1:00:00'];
        yield 'zero' => [0, '0:00:00'];
        yield 'long duration never wraps to days format' => [90185, '25:03:05'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideOutOfRangeVO2maxShapeValues')]
    public function testGetPrognosisByShapeReturnsFallbackForOutOfRangeVO2max(float $invalidShape): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 1.0, $invalidShape, new FakeTranslator());

        $this->assertSame('-', $race->getPrognosisByShape());
    }

    /**
     * @return \Iterator<string, array<float>>
     */
    public static function provideOutOfRangeVO2maxShapeValues(): \Iterator
    {
        yield 'zero (default/unset)' => [0.0];
        yield 'just below minimum (15)' => [14.9];
        yield 'just above maximum (90)' => [90.1];
        yield 'far below minimum' => [-10.0];
    }

    public function testGetShapeDeviationReturnsFallbackForOutOfRangeVO2maxShape(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getS')
            ->willReturn(3600.0);
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 1.0, 0.0, new FakeTranslator());

        $this->assertSame('-', $race->getShapeDeviation());
    }

    public function testGetPrognosisByHeartRateReturnsFallbackWhenActivitysVO2maxIsOutOfRange(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(5.0);
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame('-', $race->getPrognosisByHeartRate());
    }

    public function testGetPrognosisByHeartRateAfterCorrectionReturnsFallbackWhenCorrectedValueIsOutOfRange(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(50.0);
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 0.1, 50.0, new FakeTranslator());

        $this->assertSame('-', $race->getPrognosisByHeartRateAfterCorrection());
    }

    public function testGetPrognosisByShapeReturnsHoursMinutesSecondsFormatForValidVO2max(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());
        $result = $race->getPrognosisByShape();

        $this->assertMatchesRegularExpression('/^\d+:\d{2}:\d{2}$/', $result);
    }

    public function testGetPrognosisByShapeReturnsFallbackWhenDistanceIsNull(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getDistance')
            ->willReturn(null);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame('-', $race->getPrognosisByShape());
    }

    public function testGetPrognosisByHeartRateReturnsHoursMinutesSecondsFormatForValidVO2max(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getVO2max')
            ->willReturn(45.0);
        $activity->method('getDistance')
            ->willReturn(10.0);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $result = $race->getPrognosisByHeartRate();

        $this->assertMatchesRegularExpression('/^\d+:\d{2}:\d{2}$/', $result);
    }

    public function testRaceWithoutVO2maxHasNoPrognosisByHeartRate(): void
    {
        $activity = new Training()->setDistance(10.0);
        $race = new RaceAnalysis($activity, 0.9, 50.0, new FakeTranslator());

        $this->assertNull($race->getVO2maxByHeartRateAfterCorrection());
        $this->assertSame('-', $race->getPrognosisByHeartRate());
        $this->assertSame('-', $race->getPrognosisByHeartRateAfterCorrection());
    }

    public function testRaceWithoutDurationHasNoShapeDeviation(): void
    {
        $activity = $this->createActivityMock();
        $activity->method('getDistance')
            ->willReturn(10.0);
        $activity->method('getS')
            ->willReturn(0.01);

        $race = new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());

        $this->assertSame('-', $race->getShapeDeviation());
    }
}
