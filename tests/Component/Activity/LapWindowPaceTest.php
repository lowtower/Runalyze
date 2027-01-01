<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\LapWindow;
use App\Component\Activity\LapWindowOptions;
use App\Component\Activity\LapWindowTable;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\Value\Duration;
use App\Component\Configuration\Parameter\HeartRateUnit;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Services\Import\Parser\FitWorkoutStep;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class LapWindowPaceTest extends KernelTestCase
{
    use RendersPagesTrait;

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
        $page = $this->renderPage('activity/tool/laps_table.html.twig', $data['table']);
        $html = $page->html();
        $cells = $this->cellTexts($page);

        $this->assertCount(0, $page->filter('table#rounds-info-window[data-runalyze-tablesorter]'));
        $this->assertCount(0, $page->filter('script, img'));
        $this->assertContains($lap, $cells);
        $this->assertContains('+' . $difference, $page->filter('td .text-success')->each(static fn (Crawler $value): string => $value->text()));
        $this->assertContains($target, $cells);
        $this->assertStringContainsString($average, $page->filter('p')->text());
        $this->assertSame('1', $data['distance']);
        $this->assertContains("230\u{A0}W", $cells);
        $this->assertContains("130\u{A0}bpm", $cells);
        $this->assertContains("140\u{A0}bpm", $cells);
        $this->assertStringContainsString('&lt;img src=x&gt;', $html);
        $this->assertStringContainsString('&lt;img src=y&gt;', $html);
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

        $cells = $this->cellTexts($this->renderPage('activity/tool/laps_table.html.twig', $data['table']));

        $this->assertTrue($data['has_handmade_splits']);
        $this->assertTrue($data['handmade_laps_differ']);
        $this->assertSame('', $data['distance']);
        $this->assertContains("5:00\u{A0}min/km", $cells);
        $this->assertNotContains("4:40\u{A0}min/km", $cells);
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
        $this->assertContains("150\u{A0}bpm", $this->cellTexts($this->renderPage('activity/tool/laps_table.html.twig', $table->templateData())));
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function sportUnits(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer->value, "4:40\u{A0}min/km", "0:20\u{A0}min/km", "5:33\u{A0}min/km", "4:55\u{A0}min/km"];
        yield 'speed' => [PaceUnit::KilometerPerHour->value, "12,9\u{A0}km/h", "0,9\u{A0}km/h", "10,8\u{A0}km/h", "12,2\u{A0}km/h"];
    }
}
