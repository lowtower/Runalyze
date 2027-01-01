<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\TrainingView\Box\GradeAdjustedPace;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class GradeAdjustedPaceTest extends TestCase
{
    #[DataProvider('units')]
    public function testDisplaysAdjustedPaceInTheSportUnit(int $unit, string $expectedValue, string $expectedUnit, string $expectedLabel): void
    {
        $translator = new FakeTranslator();
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('sport')->willReturn(SportDetails::fromRow([
            'internal_sport_id' => InternalSport::Running->value,
            'speed' => $unit,
        ]));
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 1.0,
            ActivityDetails::TIME_IN_SECONDS => 360,
        ], $translator));
        $context->method('trackdata')->willReturn(new TrackSeries([
            TrackSeries::TIME => [0, 100, 200, 300],
            TrackSeries::DISTANCE => [0, 0.3, 0.6, 1],
        ]));
        $context->method('route')->willReturn(new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [125, 125, 125, 125],
        ]));
        $context->method('hasRoute')->willReturn(true);
        $context->method('hasTrackdata')->willReturn(true);

        $this->assertTrue(GradeAdjustedPace::hasPace($context));
        $data = new GradeAdjustedPace($context, $translator)->templateData();

        $this->assertSame($expectedValue, $data['value']);
        $this->assertSame($expectedUnit, $data['unit']);
        $this->assertSame('avg. ' . $expectedLabel, $data['info']);
        $this->assertSame('grade-adjusted-pace', $data['glossary']);
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function units(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer->value, '5:00', '/km', 'GAP'];
        yield 'speed' => [PaceUnit::KilometerPerHour->value, '12,0', "\u{A0}km/h", 'GAP Speed'];
    }
}
