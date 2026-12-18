<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Box;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionPaceRow;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Trackdata\Entity as Trackdata;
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
        $activity = new Activity([
            Activity::DISTANCE => 5.0,
            Activity::TIME_IN_SECONDS => 1500,
        ], $translator);
        $settings = new AccountActivityViewSettings($configuration);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('viewSettings')->willReturn($settings);
        $context->method('activityPlotSettings')->willReturn($settings->plotSettings());
        $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, $settings));
        $context->method('sport')->willReturn(new Sport([
            Sport::PACE_UNIT => $sportUnit,
        ]));
        $context->method('trackdata')->willReturn(new Trackdata([], $translator));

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
        yield 'metric speed complement' => [DistanceUnitSystem::METRIC, PaceEnum::SECONDS_PER_KILOMETER, [
            ['5:00', '/km'],
            ['12,0', '&nbsp;km/h'],
        ]];
        yield 'imperial speed complement' => [DistanceUnitSystem::IMPERIAL, PaceEnum::SECONDS_PER_MILE, [
            ['8:03', '/mi'],
            ['7,5', '&nbsp;mph'],
        ]];
        yield 'metric pace complement' => [DistanceUnitSystem::METRIC, PaceEnum::KILOMETER_PER_HOUR, [
            ['12,0', '&nbsp;km/h'],
            ['5:00', '/km'],
        ]];
        yield 'imperial pace complement' => [DistanceUnitSystem::IMPERIAL, PaceEnum::MILES_PER_HOUR, [
            ['7,5', '&nbsp;mph'],
            ['8:03', '/mi'],
        ]];
    }
}
