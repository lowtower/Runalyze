<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class HeartRateTest extends TestCase
{
    public function testDefaultDisplayUsesMaximum(): void
    {
        $hr = new HeartRate(160, new Athlete(maximalHR: 200, restingHR: 40));

        $this->assertSame("80\u{A0}%", $hr->string());
        $this->assertSame(80.0, $hr->inPercent());
        $this->assertSame("160\u{A0}bpm", new HeartRate(160)->string());
    }

    public function testPercentagesUseUnroundedBpmAndKeepValuesAboveMaximum(): void
    {
        $hr = new HeartRate(160.5, new Athlete(maximalHR: 200, restingHR: 40));

        $this->assertSame(161, $hr->inBPM());
        $this->assertSame(80.0, $hr->inHRmax());
        $this->assertSame(75.0, $hr->inHRrest());

        $hr->setBPM(208);
        $this->assertSame("104\u{A0}%", $hr->string());
        $this->assertSame(105.0, $hr->inHRrest());
    }

    public function testWithoutAthlete(): void
    {
        $HR = new HeartRate(150);

        $this->assertFalse($HR->canShowInHRmax());
        $this->assertFalse($HR->canShowInHRrest());
        $this->assertSame(150, $HR->inBPM());
    }

    public function testDynamicSetting(): void
    {
        $HR = new HeartRate(150);
        $this->assertSame(150, $HR->inBPM());

        $HR->setBPM(120);
        $this->assertSame(120, $HR->inBPM());
    }

    public function testWithAthlete(): void
    {
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40));

        $this->assertTrue($HR->canShowInHRmax());
        $this->assertTrue($HR->canShowInHRrest());
        $this->assertEquals(80, $HR->inHRmax());
        $this->assertEquals(75, $HR->inHRrest());
    }

    public function testWithOnlyHRmax(): void
    {
        $HR = new HeartRate(150, new Athlete(Gender::None, 200));

        $this->assertTrue($HR->canShowInHRmax());
        $this->assertFalse($HR->canShowInHRrest());
        $this->assertEquals(75, $HR->inHRmax());
    }

    public function testConstructingWithNullValueDoesNotThrowByItself(): void
    {
        $HR = new HeartRate(null);

        $this->assertFalse($HR->canShowInHRmax());
        $this->assertFalse($HR->canShowInHRrest());
    }

    public function testInBpmReturnsNullWithoutDeprecationForNullValue(): void
    {
        $HR = new HeartRate(null);

        $deprecations = $this->captureDeprecations(function () use ($HR, &$result): void {
            $result = $HR->inBPM();
        });

        $this->assertSame([], $deprecations);
        $this->assertNull($result);
    }

    public function testSetBpmToNullAfterConstructionReturnsNullFromInBpmWithoutDeprecation(): void
    {
        $HR = new HeartRate(150);
        $HR->setBPM(null);

        $deprecations = $this->captureDeprecations(function () use ($HR, &$result): void {
            $result = $HR->inBPM();
        });

        $this->assertSame([], $deprecations);
        $this->assertNull($result);
    }

    public function testInHRmaxReturnsNullForNullValueWithoutDeprecation(): void
    {
        $HR = new HeartRate(null, new Athlete(Gender::None, 200, 40));

        $deprecations = $this->captureDeprecations(function () use ($HR, &$result): void {
            $result = $HR->inHRmax();
        });

        $this->assertSame([], $deprecations);
        $this->assertNull($result);
    }

    public function testInHRrestReturnsNullForNullValueWithoutDeprecation(): void
    {
        $HR = new HeartRate(null, new Athlete(Gender::None, 200, 40));

        $deprecations = $this->captureDeprecations(function () use ($HR, &$result): void {
            $result = $HR->inHRrest();
        });

        $this->assertSame([], $deprecations);
        $this->assertNull($result);
    }

    public function testInPercentReturnsNullForNullValueRegardlessOfPreferredUnit(): void
    {
        $HR = new HeartRate(null, new Athlete(Gender::None, 200, 40));

        $this->assertNull($HR->inPercent());
    }

    public function testAsBpmFormatsValueWithUnit(): void
    {
        $HR = new HeartRate(160);

        $this->assertSame("160\u{A0}bpm", $HR->asBPM());
    }

    public function testAsHRmaxFormatsPercentageWithUnit(): void
    {
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40));

        $this->assertSame("80\u{A0}%", $HR->asHRmax());
    }

    public function testAsHRrestFormatsPercentageWithUnit(): void
    {
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40));

        $this->assertSame("75\u{A0}%", $HR->asHRrest());
    }

    public function testGetHRmaxReturnsAthletesMaximalHeartRate(): void
    {
        $HR = new HeartRate(150, new Athlete(Gender::None, 200, 40));

        $this->assertSame(200, $HR->getHRmax());
    }

    public function testGetHRmaxReturnsNullWithoutAthlete(): void
    {
        $HR = new HeartRate(150);

        $this->assertNull($HR->getHRmax());
    }

    public function testGetHRrestReturnsAthletesRestingHeartRate(): void
    {
        $HR = new HeartRate(150, new Athlete(Gender::None, 200, 40));

        $this->assertSame(40, $HR->getHRrest());
    }

    public function testGetHRrestReturnsNullWithoutAthlete(): void
    {
        $HR = new HeartRate(150);

        $this->assertNull($HR->getHRrest());
    }

    public function testGetHRrestReturnsNullWhenAthleteHasOnlyMaximalHeartRate(): void
    {
        $HR = new HeartRate(150, new Athlete(Gender::None, 200));

        $this->assertNull($HR->getHRrest());
    }

    public function testInHRmaxReturnsNullWithoutAthleteInsteadOfCrashing(): void
    {
        $HR = new HeartRate(160);

        $this->assertNull($HR->inHRmax());
    }

    public function testInHRrestReturnsNullWithoutAthleteInsteadOfCrashing(): void
    {
        $HR = new HeartRate(160);

        $this->assertNull($HR->inHRrest());
    }

    public function testInPercentReturnsNullWithoutAthleteInsteadOfCrashing(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRMAX);
        $HR = new HeartRate(160, preferredUnit: $unit);

        $this->assertNull($HR->inPercent());
    }

    public function testStringUsesBpmWhenPreferredUnitIsBpm(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::BPM);
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40), preferredUnit: $unit);

        $this->assertSame("160\u{A0}bpm", $HR->string());
    }

    public function testStringUsesHRmaxWhenPreferredUnitIsHRmaxAndAthleteKnown(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRMAX);
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40), preferredUnit: $unit);

        $this->assertSame("80\u{A0}%", $HR->string());
    }

    public function testStringUsesHRreserveWhenPreferredUnitIsHRreserveAndAthleteKnown(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRRESERVE);
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40), preferredUnit: $unit);

        $this->assertSame("75\u{A0}%", $HR->string());
    }

    public function testStringFallsBackToBpmWhenAthleteUnknownEvenIfPreferredUnitIsPercentage(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRMAX);
        $HR = new HeartRate(160, preferredUnit: $unit);

        $this->assertSame("160\u{A0}bpm", $HR->string());
    }

    public function testInPercentReturnsHRmaxValueWhenPreferredUnitIsHRmax(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRMAX);
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40), preferredUnit: $unit);

        $this->assertEqualsWithDelta(80.0, $HR->inPercent(), PHP_FLOAT_EPSILON);
    }

    public function testInPercentReturnsHRrestValueWhenPreferredUnitIsHRreserve(): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRRESERVE);
        $HR = new HeartRate(160, new Athlete(Gender::None, 200, 40), preferredUnit: $unit);

        $this->assertEqualsWithDelta(75.0, $HR->inPercent(), PHP_FLOAT_EPSILON);
    }

    #[DataProvider('invalidAthleteHeartRates')]
    public function testInvalidHeartRateReferenceValuesDoNotProduceInvalidPercentages(?int $maximum, ?int $resting, ?float $expectedMaximum, string $expectedDisplay): void
    {
        $translator = new FakeTranslator();
        $unit = new HeartRateUnit($translator);
        $unit->set(HeartRateUnit::HRRESERVE);

        $heartRate = new HeartRate(150, new Athlete(maximalHR: $maximum, restingHR: $resting), $unit);

        $this->assertSame($expectedMaximum !== null, $heartRate->canShowInHRmax());
        $this->assertFalse($heartRate->canShowInHRrest());
        $this->assertSame($expectedMaximum, $heartRate->inHRmax());
        $this->assertNull($heartRate->inHRrest());
        $this->assertSame($expectedMaximum, $heartRate->inPercent());
        $this->assertSame($expectedDisplay, $heartRate->string());
    }

    /**
     * @return iterable<string, array{?int, ?int, ?float, string}>
     */
    public static function invalidAthleteHeartRates(): iterable
    {
        yield 'unknown maximum' => [null, 50, null, "150\u{A0}bpm"];
        yield 'zero maximum' => [0, 50, null, "150\u{A0}bpm"];
        yield 'negative maximum' => [-200, 50, null, "150\u{A0}bpm"];
        yield 'unknown resting' => [200, null, 75.0, "75\u{A0}%"];
        yield 'zero resting' => [200, 0, 75.0, "75\u{A0}%"];
        yield 'negative resting' => [200, -50, 75.0, "75\u{A0}%"];
        yield 'resting equals maximum' => [200, 200, 75.0, "75\u{A0}%"];
        yield 'resting exceeds maximum' => [200, 210, 75.0, "75\u{A0}%"];
    }

    /**
     * @return string[]
     */
    private function captureDeprecations(callable $callback): array
    {
        $deprecations = [];
        set_error_handler(
            static function (int $errno, string $errstr) use (&$deprecations): bool {
                $deprecations[] = $errstr;

                return true;
            },
            E_DEPRECATED
        );

        try {
            $callback();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }
}
