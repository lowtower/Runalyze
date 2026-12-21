<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\Common\Filter;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Exception\InvalidDataException;
use Runalyze\Parser\Activity\Common\Filter\OutOfRangeValueFilter;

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
        $this->Filter->setLogger(new Logger('test', [$handler]));
        $this->Filter->filter($this->Container);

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
}
