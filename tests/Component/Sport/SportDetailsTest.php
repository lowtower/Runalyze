<?php

declare(strict_types=1);

namespace App\Tests\Component\Sport;

use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SportDetailsTest extends TestCase
{
    public function testRowIsConverted(): void
    {
        $sport = SportDetails::fromRow([
            'id' => '7',
            'name' => 'Running',
            'img' => 'icons8-Running',
            'speed' => (string) PaceUnit::SecondsPerKilometer->value,
            'internal_sport_id' => (string) InternalSport::Running->value,
            'distances' => '1',
            'outside' => '1',
            'is_main' => '1',
            'hr_zone_bounds' => '60|70|80',
            'main_equipmenttypeid' => '3',
            'pace_zones' => '[{"name":"Tempo","pace":270.0}]',
        ]);

        $this->assertSame(7, $sport->id);
        $this->assertSame('Running', $sport->name);
        $this->assertStringContainsString('icons8-Running', $sport->icon());
        $this->assertSame(PaceUnit::SecondsPerKilometer, $sport->paceUnit);
        $this->assertSame(InternalSport::Running, $sport->internalSport);
        $this->assertTrue($sport->hasDistances);
        $this->assertTrue($sport->isOutside);
        $this->assertTrue($sport->isMain);
        $this->assertSame(['60', '70', '80'], $sport->hrZoneBounds);
        $this->assertSame(3, $sport->mainEquipmentTypeId);
        $this->assertSame([[
            'name' => 'Tempo',
            'pace' => 270.0,
        ]], $sport->paceZones);
    }

    public function testEmptyRowEqualsTheDefaults(): void
    {
        $this->assertEquals(new SportDetails(), SportDetails::fromRow([]));
    }

    public function testUnknownValuesFallBackToTheDefaults(): void
    {
        $sport = SportDetails::fromRow([
            'speed' => 999,
            'internal_sport_id' => 999,
        ]);

        $this->assertSame(PaceUnit::KilometerPerHour, $sport->paceUnit);
        $this->assertSame(InternalSport::Generic, $sport->internalSport);
    }
}
