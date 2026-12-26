<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FitWorkoutStep;

// #TSC
final class FitWorkoutStepTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var FitWorkoutStep
     */
    protected $underTest;

    protected function setUp(): void
    {
        $this->underTest = new FitWorkoutStep();

        $valLap0 = [
            'intensity' => ['0', 'active'],
            'custom_target_speed_low' => ['3175', '11.430 km/h'],
            'custom_target_speed_high' => ['3333', '11.999 km/h'],
        ];
        $valLap1 = [
            'weight_display_unit' => ['1', 'kilogram'],
        ];
        $valLap2 = [
            'intensity' => ['1', 'rest'],
            'custom_target_heart_rate_low' => ['128', '128 bpm'],
            'custom_target_heart_rate_high' => ['190', '190 bpm'],
        ];

        $this->underTest->collectWorkoutstep($valLap0);
        $this->underTest->collectWorkoutstep($valLap1);
        $this->underTest->collectWorkoutstep($valLap2);
    }

    public function testLap0Speed(): void
    {
        $lap = 0;
        $this->assertSame(LapIntensity::Active, $this->underTest->getIntensity($lap));
        $this->assertEquals([
            FitWorkoutStep::ADD_TARGET_SPEED . ' low' => 3.175,
            FitWorkoutStep::ADD_TARGET_SPEED . ' high' => 3.333,
        ], $this->underTest->getSplitAdditionals($lap));
    }

    public function testLap1Speed(): void
    {
        $lap = 1;
        $this->assertNull($this->underTest->getIntensity($lap));
        $this->assertNull($this->underTest->getSplitAdditionals($lap));
    }

    public function testLap2Hr(): void
    {
        $lap = 2;
        $this->assertSame(LapIntensity::Rest, $this->underTest->getIntensity($lap));
        $this->assertEquals([
            FitWorkoutStep::ADD_TARGET_HR . ' low' => 128,
            FitWorkoutStep::ADD_TARGET_HR . ' high' => 190,
        ], $this->underTest->getSplitAdditionals($lap));
    }

    public function testUnknownIntensityIsIgnored(): void
    {
        $this->underTest->collectWorkoutstep([
            'intensity' => ['7', 'ramp_up'],
        ]);

        $this->assertNull($this->underTest->getIntensity(3));
    }
}
