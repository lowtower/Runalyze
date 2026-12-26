<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;

#[Group('default')]
final class RaceResultDetailsTest extends TestCase
{
    public function testRowIsConverted(): void
    {
        $expected = new RaceResultDetails('Autumn Run', 10.0, 2400.5, 10, 5, 2, 200, 100, 20);
        $row = [
            'name' => 'Autumn Run',
            'official_distance' => '10.00',
            'official_time' => '2400.5',
            'place_total' => '10',
            'place_gender' => '5',
            'place_ageclass' => '2',
            'participants_total' => '200',
            'participants_gender' => '100',
            'participants_ageclass' => '20',
        ];

        $this->assertEquals($expected, RaceResultDetails::fromRow($row));
    }

    public function testMissingPlacesStayUnknown(): void
    {
        $raceResult = RaceResultDetails::fromRow([
            'name' => 'Autumn Run',
            'place_total' => null,
        ]);

        $this->assertNull($raceResult->placeTotal);
        $this->assertNull($raceResult->participantsAgeclass);
    }
}
