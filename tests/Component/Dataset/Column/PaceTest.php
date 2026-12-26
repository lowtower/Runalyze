<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\Column\Pace;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class PaceTest extends TestCase
{
    /**
     * @param array{class: string, style: string}|null $expectedBar
     */
    #[DataProvider('paceValues')]
    public function testPaceTextAndBar(
        ?float $distance,
        int $duration,
        ?int $durationWithDistance,
        ?int $unit,
        string $expectedText,
        ?array $expectedBar
    ): void {
        $sport = $unit === null ? null : SportDetails::fromRow([
            'internal_sport_id' => InternalSport::Running->value,
            'speed' => $unit,
        ]);

        $translator = new FakeTranslator();
        $context = new DatasetContext([
            ActivityDetails::DISTANCE => $distance,
            ActivityDetails::TIME_IN_SECONDS => $duration,
            Pace::DURATION_SUM_WITH_DISTANCE_KEY => $durationWithDistance,
        ], $translator, $this->createStub(DatasetMetadataProvider::class), $sport, configuration: new RunalyzeConfigurationList($translator));

        $key = new Pace($translator);
        $this->assertSame($expectedText, $key->contentFor($context));
        $this->assertSame($expectedBar, $key->valueDependendCssStyle($context));
    }

    /**
     * @return iterable<string, array{float|null, int, int|null, int|null, string, array{class: string, style: string}|null}>
     */
    public static function paceValues(): iterable
    {
        yield 'activity pace' => [5.0, 1800, null, PaceUnit::SecondsPerKilometer->value, '6:00/km', [
            'class' => 'bar gray',
            'style' => '--perc: 62%;',
        ]];
        yield 'summary uses duration with distance' => [5.0, 1800, 1500, PaceUnit::KilometerPerHour->value, "12,0\u{A0}km/h", [
            'class' => 'bar blue',
            'style' => '--perc: 54%;',
        ]];
        yield 'mixed-sport summary falls back to km/h' => [5.0, 1800, 1500, null, "12,0\u{A0}km/h", null];
        yield 'unknown sport unit falls back to km/h' => [5.0, 1800, 1500, 999, "12,0\u{A0}km/h", [
            'class' => 'bar blue',
            'style' => '--perc: 54%;',
        ]];
        yield 'no distance' => [null, 1800, 1500, PaceUnit::SecondsPerKilometer->value, '', null];
        yield 'no duration with distance' => [5.0, 1800, 0, PaceUnit::SecondsPerKilometer->value, '', null];
        yield 'activity with zero duration' => [5.0, 0, null, PaceUnit::SecondsPerKilometer->value, '-:--/km', null];
    }
}
