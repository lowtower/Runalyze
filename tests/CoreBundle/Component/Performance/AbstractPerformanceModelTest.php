<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Performance;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Performance\AbstractPerformanceModel;

final readonly class HalvingModel extends AbstractPerformanceModel
{
    /**
     * @param array<int, int> $trimp
     */
    public function __construct(array $trimp)
    {
        parent::__construct($trimp, 1.0, 0.5, 2.0, 0.25, 3);
    }
}

#[Group('default')]
final class AbstractPerformanceModelTest extends TestCase
{
    public function testValuesDecreaseEveryDayAndIncreaseWithEveryActivity(): void
    {
        $model = new HalvingModel([
            -2 => 80,
            0 => 40,
        ]);
        $days = [-2, -1, 0];

        $this->assertSame([80, 40, 60], array_map($model->fitnessAt(...), $days));
        $this->assertSame([160, 40, 90], array_map($model->fatigueAt(...), $days));
        $this->assertSame([-400, -80, -210], array_map($model->performanceAt(...), $days));
        $this->assertSame(80, $model->maxFitness());
        $this->assertSame(160, $model->maxFatigue());
    }

    public function testModelContinuesUntilToday(): void
    {
        $model = new HalvingModel([
            -3 => 80,
        ]);

        $this->assertSame(10, $model->fitnessAt(0));
        $this->assertSame(0, $model->fitnessAt(1));
    }

    public function testValuesAreZeroOutsideOfTheModel(): void
    {
        $model = new HalvingModel([80]);

        $this->assertSame(0, $model->fitnessAt(-1));
        $this->assertSame(0, $model->fatigueAt(-1));
        $this->assertSame(0, $model->performanceAt(-1));
    }

    public function testValuesAreZeroWithoutActivities(): void
    {
        $model = new HalvingModel([]);

        $this->assertSame(0, $model->fitnessAt(0));
        $this->assertSame(0, $model->maxFitness());
        $this->assertSame(0, $model->maxFatigue());
    }
}
