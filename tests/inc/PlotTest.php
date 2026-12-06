<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class PlotTest extends TestCase
{
    public function testEmptyPlotRendersAnErrorInsteadOfInitializingFlot(): void
    {
        $plot = new Plot('empty');
        $javascript = $plot->getJavaScript();

        $this->assertStringContainsString('RunalyzePlot.preparePlot("empty"', $javascript);
        $this->assertStringContainsString('flot-error', $javascript);
        $this->assertStringNotContainsString('RunalyzePlot.addPlot(', $javascript);
    }

    public function testNonFiniteMeasurementsRenderAnErrorInsteadOfInvalidJson(): void
    {
        $plot = new Plot('invalid');
        $plot->Data[] = [
            'label' => 'Elevation',
            'data' => [
                1000 => 150,
                2000 => INF,
            ],
        ];

        $javascript = $plot->getJavaScript();

        $this->assertStringContainsString('flot-error', $javascript);
        $this->assertStringContainsString(__('There is an unknown problem with this plot.'), $javascript);
        $this->assertStringContainsString((string) JSON_ERROR_INF_OR_NAN, $javascript);
        $this->assertStringNotContainsString('RunalyzePlot.addPlot(', $javascript);
    }

    public function testHiddenActivitySeriesRetainsMeasurementsWithoutVisibleLinesOrAxis(): void
    {
        $plot = new Plot('hidden-distance');
        $plot->Data[] = [
            'label' => 'Distance',
            'data' => [
                1000 => 1,
                2000 => 2,
            ],
            'yaxis' => 2,
        ];

        $plot->addYAxis(2, 'right');
        $plot->hideYAxis(2);
        $plot->setLineWidth(0, 0);
        $plot->setShadowSize(0, 0);

        $this->assertSame([
            'position' => 'right',
            'alignTicksWithAxis' => 1,
            'show' => false,
        ], $plot->Options['yaxes'][1]);
        $this->assertSame(0, $plot->Data[0]['lines']['lineWidth']);
        $this->assertSame(0, $plot->Data[0]['shadowSize']);

        $javascript = $plot->getJavaScript();

        $this->assertStringContainsString('"data":[[1000,1],[2000,2]]', $javascript);
        $this->assertStringContainsString('"lines":{"lineWidth":0}', $javascript);
        $this->assertStringContainsString('"shadowSize":0', $javascript);
    }

    public function testElevationAxisAutoscalingKeepsMeasurementsWithinRoundedLimits(): void
    {
        $plot = new Plot('elevation');
        $plot->setYLimits(1, 100, 1100, true);

        $axis = $plot->Options['yaxes'][0];

        $this->assertSame(10, $axis['minTickSize']);
        $this->assertEqualsWithDelta(0.0, $axis['min'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1300.0, $axis['max'], PHP_FLOAT_EPSILON);
    }

    public function testActivityPointSeriesUsesExplicitPointSizeAndDisablesSmoothing(): void
    {
        $plot = new Plot('ground-contact');
        $plot->showPoints(2);
        $plot->smoothing(false);

        $this->assertSame([
            'show' => true,
            'lineWidth' => 2,
        ], $plot->Options['series']['points']);
        $this->assertSame([
            'apply' => false,
            'monotonicFit' => true,
        ], $plot->Options['series']['curvedLines']);
    }
}
