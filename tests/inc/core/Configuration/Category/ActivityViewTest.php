<?php

declare(strict_types=1);

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisLimit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityViewTest extends \PHPUnit\Framework\TestCase
{
    protected ActivityView $object;

    protected function setUp(): void
    {
        $this->object = new ActivityView(new \Runalyze\Tests\Fake\FakeTranslator());
    }

    public function testPresentationPlotSettingsReflectLegacyHandles(): void
    {
        $this->object->setValues([
            'TRAINING_MAP_SHOW_FIRST' => 'true',
            'TRAINING_PLOT_MODE' => ActivityPlotMode::PACE_HR_ELEVATION,
            'TRAINING_PLOT_SMOOTH' => 'true',
            'PACE_Y_LIMIT_MIN' => '180',
            'PACE_Y_LIMIT_MAX' => '480',
            'PACE_Y_AXIS_TYPE' => PaceAxisType::REVERSE,
            'PACE_HIDE_OUTLIERS' => 'true',
            'TRAINING_PLOT_SPLITS_ZERO' => 'false',
            'SHOW_SECTIONS_FULLHEIGHT' => 'true',
        ]);

        $this->assertTrue($this->object->showMapFirst());
        $this->assertTrue($this->object->getPlotMode()->showCollection());
        $this->assertTrue($this->object->shouldSmoothCurves());
        $this->assertSame('180', $this->object->getPaceAxisMinimum()->valueAsString());
        $this->assertSame('480', $this->object->getPaceAxisMaximum()->valueAsString());
        $this->assertSame(PaceAxisType::REVERSE, $this->object->getPaceAxisType()->valueAsString());
        $this->assertTrue($this->object->ignorePaceOutliers());
        $this->assertFalse($this->object->startSplitsAtZero());
        $this->assertTrue($this->object->showSectionsFullheight());
    }

    public function testRoutePrecisionReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame('5', $this->object->routePrecision()->value());
    }

    public function testRouteBreakReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame('15', $this->object->routeBreak()->value());
    }

    public function testMapFirstDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->mapFirst());
    }

    public function testMapLayerReturnsDefaultOpenStreetMap(): void
    {
        $this->assertSame('OpenStreetMap', $this->object->mapLayer());
    }

    public function testUpdateLayerChangesMapLayer(): void
    {
        $this->object->updateLayer('Satellite');

        $this->assertSame('Satellite', $this->object->mapLayer());
    }

    public function testMapZoomOnScrollDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->mapZoomOnScroll());
    }

    public function testSmoothCurvesDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->smoothCurves());
    }

    public function testUsesTimeAsXAxisDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->usesTimeAsXAxis());
    }

    public function testPlotModeReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(ActivityPlotMode::SEPERATED, $this->object->plotMode()->value());
    }

    public function testPlotModeChangeReloadsTrainingOnly(): void
    {
        $values = [
            'TRAINING_PLOT_MODE' => ActivityPlotMode::PACE_HR_ELEVATION,
        ];

        $this->assertSame(ReloadFlag::TRAINING, $this->object->updateFromValidatedValues($values));
        $this->assertTrue($this->object->plotMode()->showCollection());
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues($values));
    }

    public function testPlotPrecisionReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame('200points', $this->object->plotPrecision()->value());
    }

    public function testStartSplitsAtZeroDefaultsToTrue(): void
    {
        $this->assertTrue($this->object->startSplitsAtZero());
    }

    public function testPaceYaxisMinimumReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(PaceAxisLimit::AUTO, $this->object->paceYaxisMinimum()->value());
        $this->assertTrue($this->object->paceYaxisMinimum()->automatic());
    }

    public function testPaceYaxisMaximumReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(PaceAxisLimit::AUTO, $this->object->paceYaxisMaximum()->value());
        $this->assertTrue($this->object->paceYaxisMaximum()->automatic());
    }

    public function testPaceAxisTypeReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(PaceAxisType::AS_SPEED, $this->object->paceAxisType()->value());
    }

    public function testIgnorePaceOutliersDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->ignorePaceOutliers());
    }

    public function testDecimalsDefaultsToOne(): void
    {
        $this->assertSame(1, $this->object->decimals());
    }

    public function testShowSectionsFullheightDefaultsToFalse(): void
    {
        $this->assertFalse($this->object->showSectionsFullheight());
    }

    public function testElevationMethodReturnsConfiguredParameterWithDefaultValue(): void
    {
        $this->assertSame(ElevationMethod::THRESHOLD, $this->object->elevationMethod()->value());
        $this->assertTrue($this->object->elevationMethod()->usesThreshold());
    }

    public function testElevationMinDiffDefaultsToThree(): void
    {
        $this->assertSame(3, $this->object->elevationMinDiff());
    }
}
