<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\OutOfRangeValueFilter;

final class OutOfRangeValueFilterTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var OutOfRangeValueFilter
     */
    protected $Filter;

    /**
     * @var ActivityDataContainer
     */
    protected $Container;

    protected function setUp(): void
    {
        $this->Filter = new OutOfRangeValueFilter();
        $this->Container = new ActivityDataContainer();
    }

    public function testEmptyContainer(): void
    {
        $this->Filter->filter($this->Container);

        $checkedProperties = [
            'ActivityData' => ['Duration', 'Distance', 'EnergyConsumption', 'RPE', 'AvgHeartRate', 'MaxHeartRate', 'AvgHeartRateActive', 'AvgRespirationRate', 'MaxRespirationRate'],
            'FitDetails' => ['VO2maxEstimate', 'TrainingEffectBenefit', 'TrainingEffect', 'AnaerobicTrainingEffect', 'PerformanceCondition', 'PerformanceConditionEnd', 'SelfEvaluationFeeling', 'SelfEvaluationPerceivedEffort'],
            'WeatherData' => ['Temperature', 'WindSpeed', 'WindDirection', 'Humidity', 'AirPressure'],
        ];

        foreach ($checkedProperties as $group => $properties) {
            $values = get_object_vars($this->Container->{$group});

            foreach ($properties as $property) {
                $this->assertArrayHasKey($property, $values);
                $this->assertNull(
                    $values[$property],
                    sprintf('%s->%s should remain null for an empty container.', $group, $property)
                );
            }
        }
    }

    public function testExampleWithSomeOutOfRangeValues(): void
    {
        $this->Container->ActivityData->AvgHeartRate = 123;
        $this->Container->ActivityData->MaxHeartRate = 257;
        $this->Container->ActivityData->EnergyConsumption = 65536;
        $this->Container->ActivityData->RPE = 0;

        $handler = new TestHandler();
        $filter = new OutOfRangeValueFilter(new Logger('test', [$handler]));
        $filter->filter($this->Container);

        $this->assertEquals(123, $this->Container->ActivityData->AvgHeartRate);
        $this->assertNull($this->Container->ActivityData->MaxHeartRate);
        $this->assertNull($this->Container->ActivityData->EnergyConsumption);
        $this->assertNull($this->Container->ActivityData->RPE);

        $this->assertTrue($handler->hasWarningThatContains('fixed'));
    }

    public function testStrictMode(): void
    {
        $this->Container->ActivityData->Duration = 1234567.89;

        $this->expectException(InvalidDataException::class);

        $this->Filter->filter($this->Container, true);
    }

    #[DataProvider('valuesThatExceedTheDatabaseColumnProvider')]
    public function testValuesThatExceedTheDatabaseColumnAreRemoved(string $group, string $property, int $largestValue): void
    {
        $this->Container->{$group}->{$property} = $largestValue;
        $this->Filter->filter($this->Container);

        $this->assertEquals($largestValue, $this->Container->{$group}->{$property});

        $this->Container->{$group}->{$property} = $largestValue + 1;
        $this->Filter->filter($this->Container);

        $this->assertNull($this->Container->{$group}->{$property});
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function valuesThatExceedTheDatabaseColumnProvider(): iterable
    {
        yield 'maximum heart rate of the user' => ['ActivityData', 'MaxHeartRateUser', 240];
        yield 'elapsed time' => ['ActivityData', 'ElapsedTime', 16777215];
        yield 'elevation' => ['ActivityData', 'Elevation', 65535];
        yield 'energy in rest' => ['ActivityData', 'EnergyInRest', 65535];
        yield 'trimp' => ['ActivityData', 'Trimp', 65535];
        yield 'ground contact time' => ['ActivityData', 'AvgGroundContactTime', 65535];
        yield 'ground contact balance' => ['ActivityData', 'AvgGroundContactBalance', 65535];
        yield 'vertical oscillation' => ['ActivityData', 'AvgVerticalOscillation', 255];
        yield 'strokes' => ['ActivityData', 'TotalStrokes', 65535];
        yield 'cycles' => ['ActivityData', 'TotalCycles', 65535];
        yield 'recovery time' => ['FitDetails', 'RecoveryTime', 65535];
        yield 'HRV analysis' => ['FitDetails', 'HrvAnalysis', 65535];
        yield 'total ascent' => ['FitDetails', 'TotalAscent', 65535];
        yield 'total descent' => ['FitDetails', 'TotalDescent', 65535];
        yield 'load peak' => ['FitDetails', 'LoadPeak', 65535];
        yield 'sweat loss' => ['FitDetails', 'SweatLoss', 65535];
    }
}
