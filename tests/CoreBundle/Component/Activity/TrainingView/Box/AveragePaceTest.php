<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Box;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionPaceRow;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class AveragePaceTest extends TestCase
{
    /**
     * @param list<array{string, string}> $expected
     */
    #[DataProvider('units')]
    public function testActivityPaceRowUsesTheSportUnitAndItsComplement(string $system, int $sportUnit, array $expected): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $system,
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 5.0,
            ActivityDetails::TIME_IN_SECONDS => 1500,
        ], $translator);
        $settings = new AccountActivityViewSettings($configuration);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('viewSettings')->willReturn($settings);
        $context->method('activityPlotSettings')->willReturn($settings->plotSettings());
        $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, $settings));
        $context->method('sport')->willReturn(SportDetails::fromRow([
            'speed' => $sportUnit,
        ]));
        $context->method('trackdata')->willReturn(new TrackSeries([]));

        $boxes = new SectionPaceRow($context, $translator)->templateData()['info']['boxed_values'];

        $this->assertSame($expected, array_map(
            static fn (array $box): array => [$box['value'], $box['unit']],
            $boxes
        ));
    }

    /**
     * @return iterable<string, array{string, int, list<array{string, string}>}>
     */
    public static function units(): iterable
    {
        yield 'metric speed complement' => [DistanceUnitSystem::METRIC, PaceUnit::SecondsPerKilometer->value, [
            ['5:00', '/km'],
            ['12,0', "\u{A0}km/h"],
        ]];
        yield 'imperial speed complement' => [DistanceUnitSystem::IMPERIAL, PaceUnit::SecondsPerMile->value, [
            ['8:03', '/mi'],
            ['7,5', "\u{A0}mph"],
        ]];
        yield 'metric pace complement' => [DistanceUnitSystem::METRIC, PaceUnit::KilometerPerHour->value, [
            ['12,0', "\u{A0}km/h"],
            ['5:00', '/km'],
        ]];
        yield 'imperial pace complement' => [DistanceUnitSystem::IMPERIAL, PaceUnit::MilesPerHour->value, [
            ['7,5', "\u{A0}mph"],
            ['8:03', '/mi'],
        ]];
    }
}
