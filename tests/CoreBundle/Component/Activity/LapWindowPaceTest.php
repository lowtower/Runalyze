<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindow;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowTable;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FitWorkoutStep;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LapWindowPaceTest extends TestCase
{
    use RendersTemplatesTrait;

    #[DataProvider('sportUnits')]
    public function testDisplaysPaceGoalLapAndFitTargetInSportUnit(
        int $unit,
        string $lap,
        string $difference,
        string $target,
        string $average
    ): void {
        $targetKey = FitWorkoutStep::ADD_TARGET_SPEED . ' low';
        $heartRateKey = FitWorkoutStep::ADD_TARGET_HR . ' low';
        $unsafeKey = '<img src=x>';
        $unsafeValue = '<img src=y>';
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => 'bpm',
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 2.0,
            ActivityDetails::TIME_IN_SECONDS => 590,
            ActivityDetails::SPLITS => '',
            ActivityDetails::SPLITS_ADDITIONAL => json_encode([
                'keys' => [$targetKey, $heartRateKey, $unsafeKey],
                'data' => [
                    [
                        $targetKey => 3,
                        $heartRateKey => 130,
                        $unsafeKey => $unsafeValue,
                    ],
                    [
                        $targetKey => 4,
                        $heartRateKey => 140,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('sport')->willReturn(SportDetails::fromRow([
            'speed' => $unit,
        ]));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 280, 590],
            TrackSeries::DISTANCE => [0, 1, 2],
            TrackSeries::POWER => [230, 230, 230],
        ]));
        $context->method('titleWithComment')->willReturn('Lap pace test');

        $window = new LapWindow($context, new LapWindowOptions(distance: '1', demandedPace: '5:00'), '/activity/42/splits-info', $translator);
        $data = $window->templateData();
        $html = $this->renderTemplate('activity/tool/laps_table.html.twig', $data['table']);

        $this->assertStringContainsString('id="rounds-info-window" data-runalyze-tablesorter', $html);
        $this->assertStringNotContainsString('data-runalyze-tablesorter-selector', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<td>' . $lap . '</td>', $html);
        $this->assertStringContainsString('<td><span class="plus">+' . $difference . '</span></td>', $html);
        $this->assertStringContainsString('<td>' . $target . '</td>', $html);
        $this->assertStringContainsString('<td class="c">' . $average . '</td>', $html);
        $this->assertSame('1', $data['distance']);
        $this->assertStringContainsString('<td>230&nbsp;W</td>', $html);
        $this->assertStringContainsString('<td>130&nbsp;bpm</td>', $html);
        $this->assertStringContainsString('<td>140&nbsp;bpm</td>', $html);
        $this->assertStringContainsString('&lt;img src=x&gt;', $html);
        $this->assertStringContainsString('&lt;img src=y&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertEquals($data['table'], $window->templateData()['table']);
    }

    public function testMismatchedHandmadeLapsKeepRecordedValues(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
        ]));
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 2.0,
            ActivityDetails::TIME_IN_SECONDS => 590,
            ActivityDetails::SPLITS => 'R1.000|5:00',
        ], $translator));
        $context->method('viewSettings')->willReturn($settings);
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 280, 590],
            TrackSeries::DISTANCE => [0, 1, 2],
        ]));
        $context->method('titleWithComment')->willReturn('Recorded laps');

        $window = new LapWindow($context, new LapWindowOptions(), '/activity/42/splits-info', $translator);
        $data = $window->templateData();

        $html = $this->renderTemplate('activity/tool/laps_table.html.twig', $data['table']);

        $this->assertTrue($data['has_handmade_splits']);
        $this->assertTrue($data['handmade_laps_differ']);
        $this->assertSame('', $data['distance']);
        $this->assertStringContainsString('<td>5:00/km</td>', $html);
        $this->assertStringNotContainsString('<td>4:40/km</td>', $html);
    }

    public function testTargetHeartRateWithoutRecordedHeartRateUsesNoLegacyConfiguration(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
            'data.HF_MAX' => '200',
            'data.HF_REST' => '50',
        ]));
        $laps = new Laps($translator, $settings);
        $laps->readFrom(RoundCollection::fromString('R1.000|5:00'));
        $targetKey = FitWorkoutStep::ADD_TARGET_HR . ' low';

        $table = new LapWindowTable(
            $laps,
            new Duration(),
            0.0,
            PaceUnit::SecondsPerKilometer,
            InternalSport::Running,
            $translator,
            [
                'keys' => [$targetKey],
                'data' => [[
                    $targetKey => 150,
                ]],
            ]
        );
        $table->setAverage(300);

        $this->assertFalse($laps->at(0)->hasHR());
        $this->assertStringContainsString('<td>150&nbsp;bpm</td>', $this->renderTemplate('activity/tool/laps_table.html.twig', $table->templateData()));
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function sportUnits(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer->value, '4:40/km', '0:20/km', '5:33/km', '4:55/km'];
        yield 'speed' => [PaceUnit::KilometerPerHour->value, '12,9&nbsp;km/h', '0,9&nbsp;km/h', '10,8&nbsp;km/h', '12,2&nbsp;km/h'];
    }
}
