<?php

declare(strict_types=1);

namespace App\Tests\Component\Sport;

use App\Component\Sport\InternalSport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class InternalSportTest extends TestCase
{
    /**
     * @return iterable<string, array{int, InternalSport}>
     */
    public static function fitSports(): iterable
    {
        yield 'generic' => [0, InternalSport::Generic];
        yield 'running' => [1, InternalSport::Running];
        yield 'cycling' => [2, InternalSport::Cycling];
        yield 'transition' => [3, InternalSport::Generic];
        yield 'swimming' => [5, InternalSport::Swimming];
        yield 'walking' => [11, InternalSport::Hiking];
        yield 'cross-country skiing' => [12, InternalSport::CrossCountrySkiing];
        yield 'rowing' => [15, InternalSport::Rowing];
        yield 'mountaineering' => [16, InternalSport::Mountaineering];
        yield 'hiking' => [17, InternalSport::Hiking];
        yield 'e-biking' => [21, InternalSport::Cycling];
        yield 'snowshoeing' => [35, InternalSport::SnowShoeing];
        yield 'hiit' => [62, InternalSport::HiitCardio];
        yield 'unknown' => [999, InternalSport::Generic];
    }

    #[DataProvider('fitSports')]
    public function testFitSport(int $sport, InternalSport $expected): void
    {
        $this->assertSame($expected, InternalSport::fromFit($sport));
    }

    /**
     * @return iterable<string, array{int, int, InternalSport}>
     */
    public static function fitSubSports(): iterable
    {
        yield 'mountain e-biking' => [2, 47, InternalSport::EMtbMountain];
        yield 'strength training' => [10, 20, InternalSport::StrengthTraining];
        yield 'cardio training' => [10, 26, InternalSport::HiitCardio];
        yield 'indoor climbing' => [31, 68, InternalSport::ClimbingIndoor];
        yield 'bouldering' => [31, 69, InternalSport::Bouldering];
        yield 'unknown kind of climbing' => [31, 999, InternalSport::Generic];
        yield 'trail running' => [1, 3, InternalSport::Running];
    }

    #[DataProvider('fitSubSports')]
    public function testFitSubSport(int $sport, int $subSport, InternalSport $expected): void
    {
        $this->assertSame($expected, InternalSport::fromFit($sport, $subSport));
    }

    public function testSubSportOfGenericFitSportIsNotMistakenForSport(): void
    {
        $elliptical = 15;

        $this->assertSame(InternalSport::Rowing, InternalSport::fromFit($elliptical));
        $this->assertSame(InternalSport::Generic, InternalSport::fromFit(0, $elliptical));
    }

    /**
     * @return iterable<array{string, InternalSport}>
     */
    public static function englishNames(): iterable
    {
        yield ['Run', InternalSport::Running];
        yield ['running', InternalSport::Running];
        yield ['CYCLE', InternalSport::Cycling];
        yield ['Cycling', InternalSport::Cycling];
        yield ['Bike', InternalSport::Cycling];
        yield ['biking', InternalSport::Cycling];
        yield ['Ergometer', InternalSport::Cycling];
        yield ['Swim', InternalSport::Swimming];
        yield ['swimming', InternalSport::Swimming];
        yield ['Hiking', InternalSport::Hiking];
        yield ['Mountaineering', InternalSport::Mountaineering];
        yield ['IndoorClimbing', InternalSport::ClimbingIndoor];
        yield ['ClimbingIndoor', InternalSport::ClimbingIndoor];
        yield ['Bouldering', InternalSport::Bouldering];
        yield ['E-MTB', InternalSport::EMtbMountain];
        yield ['HIIT', InternalSport::HiitCardio];
        yield ['Cardio', InternalSport::HiitCardio];
        yield ['foobar', InternalSport::Generic];
    }

    #[DataProvider('englishNames')]
    public function testEnglishName(string $name, InternalSport $expected): void
    {
        $this->assertSame($expected, InternalSport::fromEnglishName($name));
    }

    public function testEverySportWithAProfileIsRecognizedByItsEnglishName(): void
    {
        foreach (InternalSport::cases() as $sport) {
            $this->assertSame($sport, InternalSport::fromEnglishName($sport->englishName() ?? ''));
        }
    }
}
