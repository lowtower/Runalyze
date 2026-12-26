<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Running;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\BasicEndurance;
use Runalyze\Bundle\CoreBundle\Component\Running\MarathonShape;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class MarathonShapeTest extends TestCase
{
    protected function getDefaultConfiguration(): BasicEndurance
    {
        return new BasicEndurance(new FakeTranslator());
    }

    public function testThatVerySmallVO2maxValuesAreIgnored(): void
    {
        $shape = new MarathonShape(1.0, $this->getDefaultConfiguration());

        $this->assertEqualsWithDelta(22.0, $shape->getTargetForLongJogEachWeek(), 0.1);
        $this->assertEqualsWithDelta(38.0, $shape->getTargetForWeeklyMileage(), 1.0);

        $shape = new MarathonShape(20.0, $this->getDefaultConfiguration());

        $this->assertEqualsWithDelta(22.0, $shape->getTargetForLongJogEachWeek(), 0.1);
        $this->assertEqualsWithDelta(38.0, $shape->getTargetForWeeklyMileage(), 1.0);
    }

    public function testTargetsAcrossEffectiveVO2maxValues(): void
    {
        foreach ([
            [30.0, 47.5, 24.0],
            [40.0, 66.0, 27.5],
            [50.0, 85.0, 30.0],
            [60.0, 104.0, 32.5],
            [70.0, 124.0, 34.5],
            [80.0, 145.0, 36.0],
        ] as [$vo2max, $weeklyMileage, $longJog]) {
            $shape = new MarathonShape($vo2max, $this->getDefaultConfiguration());

            $this->assertEqualsWithDelta($weeklyMileage, $shape->getTargetForWeeklyMileage(), 1.0);
            $this->assertEqualsWithDelta($longJog, $shape->getTargetForLongJogEachWeek(), 1.0);
        }
    }

    public function testWeeklyMileageUsesTheAccountHistoryWindow(): void
    {
        $configuration = $this->getDefaultConfiguration();
        $configuration->set('BE_DAYS_FOR_WEEK_KM', '28');
        $configuration->set('BE_DAYS_FOR_WEEK_KM_MIN', '7');
        $configuration->set('BE_PERCENTAGE_WEEK_KM', '1.00');

        $shape = new MarathonShape(50.0, $configuration);
        $weeklyTarget = $shape->getTargetForWeeklyMileage();

        $this->assertSame(25, $shape->getShapeFor($weeklyTarget, 0.0));
        $this->assertSame(25, $shape->getShapeFor($weeklyTarget, 0.0, 100));
        $this->assertSame(50, $shape->getShapeFor($weeklyTarget, 0.0, 14));
        $this->assertSame(100, $shape->getShapeFor($weeklyTarget, 0.0, 0));
        $this->assertSame(100, $shape->getShapeFor($weeklyTarget, 0.0, 3));
    }

    public function testShapeIsNotCappedAtOneHundredPercent(): void
    {
        $configuration = $this->getDefaultConfiguration();
        $configuration->set('BE_DAYS_FOR_LONGJOGS', '7');
        $configuration->set('BE_DAYS_FOR_WEEK_KM', '7');
        $configuration->set('BE_PERCENTAGE_WEEK_KM', '0.67');

        $shape = new MarathonShape(50.0, $configuration);

        $this->assertSame(0, $shape->getShapeFor(0.0, 0.0));
        $this->assertSame(100, $shape->getShapeFor($shape->getTargetForWeeklyMileage(), 1.0));
        $this->assertSame(200, $shape->getShapeFor(2 * $shape->getTargetForWeeklyMileage(), 2.0));
    }

    public function testSimpleExample(): void
    {
        $config = $this->getDefaultConfiguration();
        $config->set('BE_DAYS_FOR_LONGJOGS', '7');
        $config->set('BE_DAYS_FOR_WEEK_KM', '7');
        $config->set('BE_PERCENTAGE_WEEK_KM', '0.50');

        $shape = new MarathonShape(60.0, $config);

        $this->assertEqualsWithDelta(32.5, $shape->getTargetForLongJogEachWeek(), 1.0);
        $this->assertEqualsWithDelta(104.0, $shape->getTargetForWeeklyMileage(), 1.0);
        $this->assertEqualsWithDelta(75.0, $shape->getShapeFor(52.0, 1.0), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(75.0, $shape->getShapeFor(104.0, 0.5), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(100.0, $shape->getShapeFor(104.0, 1.0), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(125.0, $shape->getShapeFor(52.0, 2.0), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(100.0, $shape->getShapeFor(0.0, 2.0), PHP_FLOAT_EPSILON);
    }
}
