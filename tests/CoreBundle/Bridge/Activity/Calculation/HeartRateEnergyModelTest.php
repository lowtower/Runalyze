<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\HeartRateEnergyModel;
use Runalyze\Profile\Athlete\Gender;

#[Group('default')]
final class HeartRateEnergyModelTest extends TestCase
{
    #[DataProvider('athletes')]
    public function testEstimateForOneHour(int $gender, float $weight, int $age, int $heartRate, ?int $expected): void
    {
        $this->assertSame($expected, HeartRateEnergyModel::forAthlete($gender, $weight, $age)?->estimate($heartRate, 3600.0));
    }

    /**
     * @return iterable<string, array{int, float, int, int, int|null}>
     */
    public static function athletes(): iterable
    {
        yield 'male' => [Gender::MALE, 75.0, 35, 150, 882];
        yield 'heavier male' => [Gender::MALE, 90.0, 35, 150, 925];
        yield 'female' => [Gender::FEMALE, 65.0, 35, 150, 589];
        yield 'heart rate too low for an estimate' => [Gender::MALE, 75.0, 35, 40, null];
        yield 'unknown gender' => [Gender::NONE, 75.0, 35, 150, null];
    }

    public function testEstimateIsProportionalToTheDuration(): void
    {
        $model = HeartRateEnergyModel::forAthlete(Gender::MALE, 75.0, 35);

        $this->assertSame(441, $model?->estimate(150, 1800.0));
        $this->assertNull($model->estimate(150, 0.0));
    }
}
