<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView\Table;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\TrainingView\Section\RowMessage;
use App\Component\Activity\TrainingView\Table\TablePaceGoal;
use App\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class PaceTablesTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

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

        $data = new TablePaceGoal($context, $translator)->templateData();
        $bodies = $data['bodies'];
        $rows = $bodies[0]['rows'];
        $summary = $bodies[1]['rows'][0];

        $this->assertSame("7:30\u{A0}min/km", $rows[0]['cells'][7]['content']);
        $this->assertSame("8:20\u{A0}min/km", $rows[0]['cells'][8]['content']);
        $this->assertEquals(new SignedDifference(false, "-0:50\u{A0}min/km"), $rows[0]['cells'][9]['content']);
        $this->assertEquals(new SignedDifference(true, "+0:50\u{A0}min/km"), $rows[1]['cells'][9]['content']);
        $this->assertEquals(new SignedDifference(true, "+0:00\u{A0}min/km"), $summary['cells'][9]['content']);

        $html = $this->renderTemplate('activity/training_view/table.html.twig', $data);
        $this->assertStringContainsString('<i>Distance Goal</i></th>', $html);
        $this->assertStringContainsString('Pace Δ <i class="fa fa-fw fa-info-circle" data-runalyze-tooltip title="Plus/green means you are faster/better than&lt;br/&gt;your goal.', $html);
        $this->assertStringContainsString("<i>7:30\u{A0}min/km</i></td>", $html);
        $this->assertStringContainsString('<span class="minus text-error">-0:50' . "\u{A0}" . 'min/km</span></td>', $html);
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

        $this->assertEquals([RowMessage::warning('Pace-Goal values do not contain a valid recorded distance and duration.')], $data['messages']);
        $this->assertSame("-:--\u{A0}min/km", $data['bodies'][0]['rows'][0]['cells'][8]['content']);
        $this->assertNull($data['bodies'][0]['rows'][0]['cells'][9]['content']);
        $this->assertStringContainsString('Pace-Goal values', $this->renderTemplate('activity/training_view/table.html.twig', $data));
    }

    public function testPaceGoalWarnsIfTheActivityWasChangedAfterTheImport(): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 0.2,
            ActivityDetails::TIME_IN_SECONDS => 50,
            ActivityDetails::PACE_GOAL => json_encode([
                [
                    'pp_dist_m' => 100,
                    'pp_t_s' => 45,
                    'dist_m' => 100,
                    't_s' => 50,
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator));

        $messages = new TablePaceGoal($context, $translator)->templateData()['messages'];

        $this->assertCount(1, $messages);
        $this->assertSame('warning', $messages[0]->type);
        $this->assertStringStartsWith('Your activity distance (200m, 100%) and/or duration (0:50, 0%) differ more than 3.5%', $messages[0]->text);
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

        $data = new TableSwimLaneAggregateInterval($context, $translator)->templateData();
        $rows = $data['bodies'][0]['rows'];

        $this->assertSame("0:50\u{A0}min/100m", $rows[0]['cells'][3]['content']);
        $this->assertSame('', $rows[0]['cells'][5]['content']);
        $this->assertSame("1:00\u{A0}min/100m", $rows[1]['cells'][3]['content']);
        $this->assertSame(60, $rows[1]['cells'][4]['bar_width']);
        $this->assertEquals(new SignedDifference(false, "-0:10\u{A0}min/100m"), $rows[1]['cells'][5]['content']);
        $this->assertEquals(new SignedDifference(true, '+25'), $rows[1]['cells'][9]['content']);

        $html = $this->renderTemplate('activity/training_view/table.html.twig', $data);
        $this->assertStringContainsString('<svg width="60"', $html);
        $this->assertStringContainsString('<span class="minus text-error">-0:10' . "\u{A0}" . 'min/100m</span></td>', $html);
    }
}
