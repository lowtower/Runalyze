<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class RaceResultDataviewTest extends TestCase
{
    public function testOfficialTimeAndPlacements(): void
    {
        $view = new RaceResultDataview(new RaceResultDetails(officialTime: 2400, placeTotal: 10, placeGender: 5, placeAgeclass: 2, participantsTotal: 200, participantsGender: 100, participantsAgeclass: 20));

        $this->assertSame('40:00', $view->officialTime()->string());
        $this->assertSame('10. of 200', $view->placementTotalWithParticipants());
        $this->assertSame('2. of 20', $view->placementAgeClassWithParticipants());
        $this->assertSame('5. of 100', $view->placementGenderWithParticipants());
    }

    /**
     * @param array{place: string, tooltip: string}|null $expected
     */
    #[DataProvider('provideTooltipOfPlacementNeedsPlaceAndParticipantCountCases')]
    public function testTooltipOfPlacementNeedsPlaceAndParticipantCount(?array $expected, ?int $place, ?int $participants): void
    {
        $this->assertSame($expected, RaceResultDataview::placement(new FakeTranslator(), $place, $participants, 'of %u overall'));
    }

    /**
     * @return iterable<string, array{array{place: string, tooltip: string}|null, ?int, ?int}>
     */
    public static function provideTooltipOfPlacementNeedsPlaceAndParticipantCountCases(): iterable
    {
        yield 'place and participants' => [[
            'place' => '10.',
            'tooltip' => 'of 200 overall (first 5%)',
        ], 10, 200];
        yield 'unknown participants' => [[
            'place' => '7.',
            'tooltip' => '',
        ], 7, null];
        yield 'no participants' => [[
            'place' => '7.',
            'tooltip' => '',
        ], 7, 0];
        yield 'unknown place' => [null, null, 100];
    }
}
