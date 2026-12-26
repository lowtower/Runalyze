<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Table;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TablePaceGoal;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class PaceTablesTest extends TestCase
{
    public function testPaceGoalRowsRetainPacesAndSignedDifferences(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 0.2,
            ActivityDetails::TIME_IN_SECONDS => 110,
            ActivityDetails::PACE_GOAL => json_encode([
                [
                    'pp_dist_m' => 100,
                    'pp_t_s' => 45,
                    'dist_m' => 100,
                    't_s' => 50,
                ],
                [
                    'pp_dist_m' => 100,
                    'pp_t_s' => 65,
                    'dist_m' => 100,
                    't_s' => 60,
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator));

        $bodies = new TablePaceGoal($context, $translator)->templateData()['bodies'];
        $rows = $bodies[0]['rows'];
        $summary = $bodies[1]['rows'][0];

        $this->assertSame('7:30/km', $rows[0]['cells'][7]['content']);
        $this->assertSame('8:20/km', $rows[0]['cells'][8]['content']);
        $this->assertSame('<span class="minus">-0:50/km</span>', $rows[0]['cells'][9]['content']);
        $this->assertSame('<span class="plus">+0:50/km</span>', $rows[1]['cells'][9]['content']);
        $this->assertSame('<span class="plus">+0:00/km</span>', $summary['cells'][9]['content']);
    }

    public function testPaceGoalWithZeroRecordedDistanceAndTimeDoesNotDivideByZero(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 0.0,
            ActivityDetails::TIME_IN_SECONDS => 0,
            ActivityDetails::PACE_GOAL => json_encode([
                [
                    'pp_dist_m' => 100,
                    'pp_t_s' => 45,
                    'dist_m' => 0,
                    't_s' => 0,
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator));

        $data = new TablePaceGoal($context, $translator)->templateData();

        $this->assertStringContainsString('Pace-Goal', (string) $data['warning']);
        $this->assertSame('-:--/km', $data['bodies'][0]['rows'][0]['cells'][8]['content']);
        $this->assertSame('', $data['bodies'][0]['rows'][0]['cells'][9]['content']);
    }

    public function testSwimmingIntervalsRetainPaceBarAndDifference(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::SPLITS => '',
        ], $translator));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 50, 110],
            TrackSeries::DISTANCE => [0.0, 0.1, 0.2],
        ]));
        $context->method('swimdata')->willReturn(new SwimSeries([
            SwimSeries::POOL_LENGTH => 10000,
            SwimSeries::STROKE => [25, 20, 20],
            SwimSeries::STROKETYPE => [0, 0, 0],
            SwimSeries::SWOLF => [75, 70, 80],
        ]));

        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));

        $rows = new TableSwimLaneAggregateInterval($context, $translator)->templateData()['bodies'][0]['rows'];

        $this->assertSame('0:50/100m', $rows[0]['cells'][3]['content']);
        $this->assertSame('', $rows[0]['cells'][5]['content']);
        $this->assertSame('1:00/100m', $rows[1]['cells'][3]['content']);
        $this->assertSame('<span class="bar-chart-value" style="width:60px; top: 0px;"></span>', $rows[1]['cells'][4]['content']);
        $this->assertSame('<span style="opacity: 1.0"><span class="minus">-0:10/100m</span></span>', $rows[1]['cells'][5]['content']);
    }
}
