<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowTable;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[CoversClass(LapWindowTable::class)]
#[Group('default')]
final class LapWindowTableTest extends TestCase
{
    public function testAdditionalMeasurementsAreRenderedWithTheirLabels(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));
        $lap = new Lap(300.0, 1.0, $translator, $settings);
        $lap->setAdditionalValues([
            ActivityDetails::CADENCE => 170,
            ActivityDetails::GROUNDCONTACT => 200,
            ActivityDetails::GROUNDCONTACT_BALANCE => 50,
            ActivityDetails::VERTICAL_OSCILLATION => 100,
            ActivityDetails::VERTICAL_RATIO => 10,
            ActivityDetails::STRIDE_LENGTH => 98,
            ActivityDetails::VO2MAX => 45.0,
            ActivityDetails::POWER => 230,
            SwimSeries::STROKE => 20.5,
            ActivityDetails::TOTAL_STROKES => 100,
            SwimSeries::SWOLF => 40,
            SwimSeries::SWOLFCYCLES => 2,
            'lanes' => 4,
            'unknown' => 1,
        ]);
        $restLap = new Lap(60.0, 0.1, $translator, $settings, LapIntensity::Rest);
        $laps = new Laps($translator, $settings);
        $laps->add($lap);
        $laps->add($restLap);
        $table = new LapWindowTable(
            $laps,
            new Duration(),
            0.0,
            PaceUnit::SecondsPerKilometer,
            InternalSport::Running,
            $translator
        );

        $table->setAverage(300);

        $html = $table->html();

        $this->assertStringContainsString('Cadence', $html);
        $this->assertStringContainsString('Ground contact time', $html);
        $this->assertStringContainsString('Ground contact balance', $html);
        $this->assertStringContainsString('Vertical oscillation', $html);
        $this->assertStringContainsString('Vertical ratio', $html);
        $this->assertStringContainsString('Stride length', $html);
        $this->assertStringContainsString('VO<sub>2</sub>max', $html);
        $this->assertStringContainsString('Total strokes', $html);
        $this->assertStringContainsString('Swolf', $html);
        $this->assertStringContainsString('SWOLFcycles', $html);
        $this->assertStringContainsString('<td>20.5</td>', $html);
        $this->assertStringContainsString('<td colspan="14"></td>', $html);
    }
}
