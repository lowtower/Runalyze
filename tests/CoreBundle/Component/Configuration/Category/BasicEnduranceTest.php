<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\BasicEndurance;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class BasicEnduranceTest extends \PHPUnit\Framework\TestCase
{
    public function testMarathonShapeSettingsUseConfiguredDistancesPeriodsAndWeights(): void
    {
        $config = new BasicEndurance(new FakeTranslator());

        $this->assertSame(13, $config->getMinimalDistanceForLongJog());
        $this->assertSame(70, $config->getDaysToConsiderForLongJogs());
        $this->assertEqualsWithDelta(0.67, $config->getPercentageForWeeklyMileage(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.33, $config->getPercentageForLongJogs(), PHP_FLOAT_EPSILON);

        $config->set('BE_MIN_KM_FOR_LONGJOG', '10');
        $config->set('BE_DAYS_FOR_LONGJOGS', '35');
        $config->set('BE_DAYS_FOR_WEEK_KM', '28');
        $config->set('BE_DAYS_FOR_WEEK_KM_MIN', '7');
        $config->set('BE_PERCENTAGE_WEEK_KM', '0.60');

        $this->assertSame(10, $config->getMinimalDistanceForLongJog());
        $this->assertSame(35, $config->getDaysToConsiderForLongJogs());
        $this->assertSame(28, $config->getDaysToConsiderForWeeklyMileage());
        $this->assertSame(7, $config->getDaysToConsiderForWeeklyMileage(0));
        $this->assertSame(35, $config->getDaysToConsider());
        $this->assertEqualsWithDelta(0.60, $config->getPercentageForWeeklyMileage(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.40, $config->getPercentageForLongJogs(), PHP_FLOAT_EPSILON);
    }

    public function testDaysToConsiderForWeeklyMileageAdaptedForFirstActivityDate(): void
    {
        $config = new BasicEndurance(new FakeTranslator());

        $this->assertSame(182, $config->getDaysToConsiderForWeeklyMileage());
        $this->assertSame(182, $config->getDaysToConsiderForWeeklyMileage(365));
        $this->assertSame(150, $config->getDaysToConsiderForWeeklyMileage(150));
        $this->assertSame(92, $config->getDaysToConsiderForWeeklyMileage(92));
        $this->assertSame(70, $config->getDaysToConsiderForWeeklyMileage(42));
        $this->assertSame(70, $config->getDaysToConsiderForWeeklyMileage(0));
    }
}
