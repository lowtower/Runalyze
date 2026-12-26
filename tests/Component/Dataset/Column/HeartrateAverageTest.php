<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Account\Athlete;
use App\Component\Activity\Value\HeartRate;
use App\Component\Dataset\Column\HeartrateAverage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class HeartrateAverageTest extends TestCase
{
    public function testHeartRateBarOmitsMissingValuesAndInvalidRanges(): void
    {
        $this->assertNull(HeartrateAverage::hrBarCssStyle(null));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(null)));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(0)));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(150, new Athlete(maximalHR: 100, restingHR: 100))));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(150, new Athlete(maximalHR: 100, restingHR: 110))));
    }

    public function testHeartRateBarUsesAthleteRangeOrDefaultBounds(): void
    {
        $this->assertSame([
            'class' => 'bar gray',
            'style' => '--perc: 50%;',
        ], HeartrateAverage::hrBarCssStyle(new HeartRate(130)));
        $this->assertSame([
            'class' => 'bar red',
            'style' => '--perc: 75%;',
        ], HeartrateAverage::hrBarCssStyle(new HeartRate(160, new Athlete(maximalHR: 200, restingHR: 40)), 'bar red'));
    }
}
