<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Box;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\GradeAdjustedPace;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Tests\Fake\FakeTranslator;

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
        $context->method('activity')->willReturn(new Activity([
            Activity::DISTANCE => 1.0,
            Activity::TIME_IN_SECONDS => 360,
        ], $translator));
        $context->method('trackdata')->willReturn(new Trackdata([
            Trackdata::TIME => [0, 100, 200, 300],
            Trackdata::DISTANCE => [0, 0.3, 0.6, 1],
        ]));
        $context->method('route')->willReturn(new Route([
            Route::ELEVATIONS_ORIGINAL => [125, 125, 125, 125],
        ]));
        $context->method('hasRoute')->willReturn(true);
        $context->method('hasTrackdata')->willReturn(true);

        $this->assertTrue(GradeAdjustedPace::hasPace($context));
        $data = new GradeAdjustedPace($context, $translator)->templateData();

        $this->assertSame($expectedValue, $data['value']);
        $this->assertSame($expectedUnit, $data['unit']);
        $this->assertSame('avg. ' . $expectedLabel, $data['info']);
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function units(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer->value, '5:00', '/km', 'GAP'];
        yield 'speed' => [PaceUnit::KilometerPerHour->value, '12,0', '&nbsp;km/h', 'GAP Speed'];
    }
}
