<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\Generic;
use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\SportProfileFactory;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class SportTest extends TestCase
{
    protected Sport $Sport;

    protected function setUp(): void
    {
        $this->Sport = new Sport();
    }

    public function testEmptyEntity(): void
    {
        $this->assertSame(PaceUnit::KilometerPerHour->value, $this->Sport->getSpeed());

        $this->assertFalse($this->Sport->hasInternalSportId());
        $this->assertInstanceOf(Generic::class, $this->Sport->getInternalSport());
        $this->assertTrue($this->Sport->getInternalSport()->isCustom());
    }

    public function testRunningAndCycling(): void
    {
        $this->Sport->setInternalSportId(InternalSport::Running->value);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isRunning());

        $this->Sport->setInternalSportId(InternalSport::Cycling->value);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isCycling());
    }

    public function testAllSportProfilesCanBeConstructed(): void
    {
        foreach (InternalSport::cases() as $sport) {
            $this->Sport->setInternalSportId($sport->value);
            $profile = $this->Sport->getInternalSport();

            $this->assertSame($profile, $this->Sport->getInternalSport());
            $this->assertSame($sport, $profile->getInternalProfileEnum());
            $this->assertSame($sport === InternalSport::Generic, $profile->isCustom());
            $this->assertSame($sport === InternalSport::Running, $profile->isRunning());
            $this->assertSame(in_array($sport, [InternalSport::Cycling, InternalSport::EMtbMountain], true), $profile->isCycling());
            $this->assertSame($sport === InternalSport::Swimming, $profile->isSwimming());
        }
    }

    public function testAllSportProfilesCanBeTranslated(): void
    {
        $translator = new FakeTranslator();
        $choices = SportProfileFactory::getChoices($translator);
        $this->assertCount(count(InternalSport::cases()), $choices);
        $this->assertSame(InternalSport::Running->value, $choices['Running']);

        foreach (InternalSport::cases() as $sport) {
            $profile = SportProfileFactory::get($sport);
            $this->assertSame($sport, $profile->getInternalProfileEnum());
            $this->assertSame($sport->value, $choices[$profile->getName($translator)]);
        }
    }

    public function testProfileLabelsAndChoicesUseTheProvidedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);
        $profile = SportProfileFactory::get(InternalSport::Running);

        $this->assertSame('Running', $profile->getName(new FakeTranslator()));
        $this->assertSame('translated: Running', $profile->getName($translator));
        $this->assertSame(InternalSport::Running->value, SportProfileFactory::getChoices($translator)['translated: Running']);
    }

    /**
     * @return iterable<string, array{InternalSport, string, string, int, int, bool, bool, bool, int}>
     */
    public static function sportProfiles(): iterable
    {
        yield 'generic' => [InternalSport::Generic, 'Generic', 'icons8-Sports-Mode', 500, 120, false, false, false, PaceUnit::KilometerPerHour->value];
        yield 'running' => [InternalSport::Running, 'Running', 'icons8-Running', 880, 140, true, false, true, PaceUnit::SecondsPerKilometer->value];
        yield 'cycling' => [InternalSport::Cycling, 'Cycling', 'icons8-Regular-Biking', 770, 120, true, true, true, PaceUnit::KilometerPerHour->value];
        yield 'swimming' => [InternalSport::Swimming, 'Swimming', 'icons8-Swimming', 743, 130, true, false, false, PaceUnit::SecondsPer100m->value];
        yield 'rowing' => [InternalSport::Rowing, 'Rowing', 'icons8-Rowing', 510, 120, true, false, false, PaceUnit::SecondsPer500m->value];
        yield 'hiking' => [InternalSport::Hiking, 'Hiking', 'icons8-Trekking', 340, 100, true, false, true, PaceUnit::KilometerPerHour->value];
        yield 'mountaineering' => [InternalSport::Mountaineering, 'Bergsteigen', 'icons8-Mountaineering', 540, 120, true, false, true, PaceUnit::KilometerPerHour->value];
        yield 'snowshoeing' => [InternalSport::SnowShoeing, 'Schneeschuh', 'icons8-SnowShoeing', 450, 120, true, false, true, PaceUnit::KilometerPerHour->value];
        yield 'cross-country skiing' => [InternalSport::CrossCountrySkiing, 'Langlauf', 'icons8-CrossCountrySkiing', 500, 115, true, false, true, PaceUnit::KilometerPerHour->value];
        yield 'bouldering' => [InternalSport::Bouldering, 'Bouldering', 'icons8-Bouldern', 500, 120, false, false, false, PaceUnit::SecondsPerKilometer->value];
        yield 'indoor climbing' => [InternalSport::ClimbingIndoor, 'Climbing Indoor', 'icons8-Climbing', 500, 120, false, false, false, PaceUnit::SecondsPerKilometer->value];
        yield 'strength training' => [InternalSport::StrengthTraining, 'Krafttraining', 'icons8-Weightlift', 260, 105, false, false, false, PaceUnit::KilometerPerHour->value];
        yield 'e-mtb' => [InternalSport::EMtbMountain, 'E-MTB Berg', 'icons8-Mountain-Biking', 450, 120, true, true, true, PaceUnit::KilometerPerHour->value];
        yield 'hiit cardio' => [InternalSport::HiitCardio, 'HIIT Cardio', 'icons8-Pushups', 700, 135, false, false, false, PaceUnit::KilometerPerHour->value];
    }

    #[DataProvider('sportProfiles')]
    public function testApplyingSportProfilePreservesDefaults(
        InternalSport $sport,
        string $name,
        string $icon,
        int $calories,
        int $heartRate,
        bool $distances,
        bool $power,
        bool $outside,
        int $paceUnit
    ): void {
        $profile = SportProfileFactory::get($sport);
        $this->assertSame($name, $profile->getName(new FakeTranslator()));
        $this->assertFalse($profile->usesShortDisplay());

        $translatedName = 'translated: ' . $name;
        $this->Sport->setDataFrom($profile, $translatedName);

        $this->assertSame($sport->value, $this->Sport->getInternalSportId());
        $this->assertSame($translatedName, $this->Sport->getName());
        $this->assertSame($icon, $this->Sport->getImg());
        $this->assertSame($calories, $this->Sport->getKcal());
        $this->assertSame($heartRate, $this->Sport->getHfavg());
        $this->assertSame($distances, $this->Sport->getDistances());
        $this->assertSame($power, $this->Sport->getPower());
        $this->assertSame($outside, $this->Sport->getOutside());
        $this->assertSame($paceUnit, $this->Sport->getSpeed());
    }

    public function testInvalidStoredSportIdFallsBackToGenericProfile(): void
    {
        $this->Sport->setInternalSportId(-1);

        $this->assertInstanceOf(Generic::class, $this->Sport->getInternalSport());
        $this->assertNull($this->Sport->getInternalSportId());
        $this->assertFalse($this->Sport->hasInternalSportId());
    }

    public function testHeartRateZoneBoundsAreSortedAndCanBeCleared(): void
    {
        $this->assertNull($this->Sport->getHrZoneBounds());

        $this->Sport->setHrZoneBounds(['170', '120', '150']);

        $this->assertSame(['120', '150', '170'], $this->Sport->getHrZoneBounds());

        $this->Sport->setHrZoneBounds(null);

        $this->assertNull($this->Sport->getHrZoneBounds());
    }

    public function testUnknownStoredSpeedUnitIsReplaced(): void
    {
        $this->assertSame(PaceUnit::SecondsPerKilometer, $this->Sport->setSpeed(PaceUnit::SecondsPerKilometer->value)->getSpeedUnit());
        $this->assertSame(PaceUnit::KilometerPerHour, $this->Sport->setSpeed(255)->getSpeedUnit());
    }
}
