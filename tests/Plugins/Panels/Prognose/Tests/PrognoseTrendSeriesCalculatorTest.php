<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\BasicEndurance;
use Runalyze\Plugins\Panels\Prognose\PrognoseTrendSeriesCalculator;
use Runalyze\Sports\Running\Prognosis\VO2max;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('plugin')]
final class PrognoseTrendSeriesCalculatorTest extends TestCase
{
    public function testEmptyHistoryReturnsEmptySeries(): void
    {
        $this->assertSame([
            'prognosis' => [],
            'prognosis_with_basic_endurance' => [],
        ], new PrognoseTrendSeriesCalculator()->calculate(
            [],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            '2026-01-10'
        ));
    }

    public function testHistoryWithoutValidVO2maxProducesNoPredictions(): void
    {
        $this->assertSame([
            'prognosis' => [],
            'prognosis_with_basic_endurance' => [],
        ], new PrognoseTrendSeriesCalculator()->calculate(
            [$this->row('2026-01-10', 0, 10.0, 0.0, 0.0)],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            '2026-01-10'
        ));
    }

    public function testValidHistoryCalculatesBothPredictionSeries(): void
    {
        $today = date('Y-m-d');
        $key = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [$this->row($today, 0, 10.0, 162000.0, 3600.0)],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            $today
        );

        $this->assertArrayHasKey($key, $result['prognosis']);
        $this->assertArrayHasKey($key, $result['prognosis_with_basic_endurance']);
        $this->assertGreaterThan(0, $result['prognosis'][$key]);
        $this->assertGreaterThan(0, $result['prognosis_with_basic_endurance'][$key]);
    }

    public function testInitialTrainingContributesOnlyOnceToTheWeightedVO2maxAverage(): void
    {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $key = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [
                $this->row($yesterday, -1, 10.0, 45.0 * 3600, 3600.0),
                $this->row($today, 0, 10.0, 55.0 * 3600, 3600.0),
            ],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            $today
        );

        $expectedSeconds = VO2max::getPrognosisInSecondsFor(50.0, 10.0);
        $this->assertNotNull($expectedSeconds);
        $this->assertArrayHasKey($key, $result['prognosis']);
        $this->assertEqualsWithDelta($expectedSeconds * 1000, $result['prognosis'][$key], 0.1);
    }

    public function testOlderHistoryAppendsCurrentDayAndExpiresVO2maxWindow(): void
    {
        $today = date('Y-m-d');
        $oldDate = date('Y-m-d', strtotime('-40 days'));
        $currentKey = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [$this->row($oldDate, -40, 10.0, 162000.0, 3600.0)],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            $today
        );

        $this->assertCount(1, $result['prognosis']);
        $this->assertArrayNotHasKey($currentKey, $result['prognosis']);
    }

    public function testExpiredMileageAndLongJogWindowsKeepCurrentPredictionValid(): void
    {
        $configuration = new BasicEndurance(new FakeTranslator(), [
            'BE_DAYS_FOR_WEEK_KM' => '28',
            'BE_DAYS_FOR_WEEK_KM_MIN' => '7',
            'BE_DAYS_FOR_LONGJOGS' => '10',
            'BE_MIN_KM_FOR_LONGJOG' => '10',
            'BE_PERCENTAGE_WEEK_KM' => '0.60',
        ]);
        $today = '2026-01-10';
        $currentKey = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [
                $this->row('2025-12-31', -10, 40.0, 50.0 * 3600, 3600.0),
                $this->row('2026-01-08', -2, 20.0, 50.0 * 3600, 3600.0),
                $this->row($today, 0, 12.0, 50.0 * 3600, 3600.0),
            ],
            42.195,
            $configuration,
            1.0,
            30,
            $today
        );

        $expected = VO2max::getPrognosisInSecondsFor(50.0, 42.195);
        $expectedWithEndurance = new VO2max(50.0, true, 34.0)->getSeconds(42.195);

        $this->assertNotNull($expected);
        $this->assertNotNull($expectedWithEndurance);
        $this->assertEqualsWithDelta($expected * 1000, $result['prognosis'][$currentKey], 0.1);
        $this->assertEqualsWithDelta($expectedWithEndurance * 1000, $result['prognosis_with_basic_endurance'][$currentKey], 0.1);
    }

    public function testInvalidPlotDateIsOmittedWithoutLosingTrainingHistory(): void
    {
        $today = '2026-01-10';
        $key = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [
                $this->row('invalid-date', -1, 10.0, 45.0 * 3600, 3600.0),
                $this->row($today, 0, 10.0, 55.0 * 3600, 3600.0),
            ],
            10.0,
            new BasicEndurance(new FakeTranslator()),
            1.0,
            30,
            $today
        );

        $expected = VO2max::getPrognosisInSecondsFor(50.0, 10.0);
        $this->assertNotNull($expected);
        $this->assertCount(1, $result['prognosis']);
        $this->assertCount(1, $result['prognosis_with_basic_endurance']);
        $this->assertArrayHasKey($key, $result['prognosis']);
        $this->assertArrayHasKey($key, $result['prognosis_with_basic_endurance']);
        $this->assertEqualsWithDelta($expected * 1000, $result['prognosis'][$key], 0.1);
    }

    public function testConfiguredMinimumMileageWindowAndWeightedLongJogsDeterminePrediction(): void
    {
        $configuration = new BasicEndurance(new FakeTranslator(), [
            'BE_DAYS_FOR_WEEK_KM' => '28',
            'BE_DAYS_FOR_WEEK_KM_MIN' => '7',
            'BE_DAYS_FOR_LONGJOGS' => '10',
            'BE_MIN_KM_FOR_LONGJOG' => '10',
            'BE_PERCENTAGE_WEEK_KM' => '0.60',
        ]);
        $today = '2026-01-10';
        $key = strtotime($today . ' 12:00') . '000';

        $result = new PrognoseTrendSeriesCalculator()->calculate(
            [
                $this->row('2026-01-03', -7, 30.0, 50.0 * 3600, 3600.0),
                $this->row('2026-01-08', -2, 20.0, 50.0 * 3600, 3600.0),
                $this->row($today, 0, 12.0, 50.0 * 3600, 3600.0),
            ],
            42.195,
            $configuration,
            1.0,
            30,
            $today
        );

        $expected = new VO2max(50.0, true, 50.0)->getSeconds(42.195);
        $this->assertNotNull($expected);
        $this->assertEqualsWithDelta($expected * 1000, $result['prognosis_with_basic_endurance'][$key], 0.1);
    }

    /**
     * @return array{date_age: int, date: string, distance: float, vo2max_weighted: float, vo2max_sum_time: float}
     */
    private function row(string $date, int $age, float $distance, float $weighted, float $seconds): array
    {
        return [
            'date_age' => $age,
            'date' => $date,
            'distance' => $distance,
            'vo2max_weighted' => $weighted,
            'vo2max_sum_time' => $seconds,
        ];
    }
}
