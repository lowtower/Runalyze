<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\LapWindow;
use App\Component\Activity\LapWindowOptions;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class LapWindowTest extends TestCase
{
    /**
     * @param list<string> $expectedDurations
     */
    #[DataProvider('optionsAndSplits')]
    public function testLapsAreCalculatedFromTheRecordedTrack(LapWindowOptions $options, string $splits, array $expectedDurations): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 3.0,
            ActivityDetails::TIME_IN_SECONDS => 900,
            ActivityDetails::SPLITS => $splits,
        ], $translator));
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => range(0, 900, 5),
            TrackSeries::DISTANCE => range(0, 3, 1 / 60),
        ]));
        $context->method('swimdata')->willReturn(new SwimSeries());

        $data = new LapWindow($context, $options, '/activity/42/splits-info', $translator)->templateData();

        $durationColumn = array_search('Duration', array_column(array_slice($data['table']['columns'], 1), 'label'), true);
        $this->assertSame($expectedDurations, array_map(
            static fn (array $row): mixed => $row['values'][$durationColumn],
            $data['table']['rows']
        ));
    }

    /**
     * @return iterable<string, array{LapWindowOptions, string, list<string>}>
     */
    public static function optionsAndSplits(): iterable
    {
        yield 'laps of equal time' => [new LapWindowOptions(time: '6:00'), '', ['6:00', '6:00', '3:00']];
        yield 'lap time longer than the activity' => [new LapWindowOptions(time: '60:00'), '', ['15:00']];
        yield 'manual times' => [new LapWindowOptions(manualTimes: "+2', 8'"), '', ['2:00', '8:00', '5:00']];
        yield 'laps of equal distance' => [new LapWindowOptions(distance: '2'), '', ['10:00', '5:00']];
        yield 'manual distances' => [new LapWindowOptions(manualDistances: '1,2.5'), '', ['5:00', '7:30', '2:30']];
        yield 'splits with a few seconds missing' => [new LapWindowOptions(), 'R1.000|5:00-1.980|9:55', ['5:00', '10:00']];
        yield 'splits a few seconds longer than the track' => [new LapWindowOptions(), 'R1.000|5:00-2.000|10:05', ['5:00', '10:00']];
        yield 'splits with a different time are cut by distance' => [new LapWindowOptions(), 'R1.000|4:00-2.000|9:00', ['5:00', '10:00']];
    }
}
