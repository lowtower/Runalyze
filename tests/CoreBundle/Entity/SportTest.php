<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\Generic;
use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\SportProfileFactory;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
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
        $this->assertSame(PaceEnum::KILOMETER_PER_HOUR, $this->Sport->getSpeed());

        $this->assertFalse($this->Sport->hasInternalSportId());
        $this->assertInstanceOf(Generic::class, $this->Sport->getInternalSport());
        $this->assertTrue($this->Sport->getInternalSport()->isCustom());
    }

    public function testRunningAndCycling(): void
    {
        $this->Sport->setInternalSportId(SportProfile::RUNNING);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isRunning());

        $this->Sport->setInternalSportId(SportProfile::CYCLING);

        $this->assertTrue($this->Sport->hasInternalSportId());
        $this->assertTrue($this->Sport->getInternalSport()->isCycling());
    }

    public function testAllSportProfilesCanBeConstructedWithoutRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            foreach (SportProfile::getEnum() as $id) {
                $this->Sport->setInternalSportId($id);
                $profile = $this->Sport->getInternalSport();

                $this->assertSame($profile, $this->Sport->getInternalSport());
                $this->assertSame($id, $profile->getInternalProfileEnum());
                $this->assertSame($id === SportProfile::GENERIC, $profile->isCustom());
                $this->assertSame($id === SportProfile::RUNNING, $profile->isRunning());
                $this->assertSame(in_array($id, [SportProfile::CYCLING, SportProfile::E_MTB_MOUNTAIN], true), $profile->isCycling());
                $this->assertSame($id === SportProfile::SWIMMING, $profile->isSwimming());
            }

            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testAllSportProfilesCanBeTranslatedWithoutRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $choices = SportProfileFactory::getChoices($translator);
            $this->assertCount(count(SportProfile::getEnum()), $choices);
            $this->assertSame(SportProfile::RUNNING, $choices['Running']);

            foreach (SportProfile::getEnum() as $id) {
                $profile = SportProfileFactory::get((string) $id);
                $this->assertSame($id, $profile->getInternalProfileEnum());
                $this->assertSame($id, $choices[$profile->getName($translator)]);
            }

            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testExplicitTranslatorIsUsedEvenWhenAnotherTranslatorIsRegistered(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);
            $profile = SportProfileFactory::get(SportProfile::RUNNING);

            $this->assertSame('Running', $profile->getName(new FakeTranslator()));
            $this->assertSame('translated: Running', $profile->getName($translator));
            $this->assertSame(SportProfile::RUNNING, SportProfileFactory::getChoices($translator)['translated: Running']);
            $this->assertTrue(TranslatorRegistry::has());
        }, new FakeTranslator());
    }

    /**
     * @return iterable<string, array{int, string, string, int, int, bool, bool, bool, int}>
     */
    public static function sportProfiles(): iterable
    {
        yield 'generic' => [SportProfile::GENERIC, 'Generic', 'icons8-Sports-Mode', 500, 120, false, false, false, PaceEnum::KILOMETER_PER_HOUR];
        yield 'running' => [SportProfile::RUNNING, 'Running', 'icons8-Running', 880, 140, true, false, true, PaceEnum::SECONDS_PER_KILOMETER];
        yield 'cycling' => [SportProfile::CYCLING, 'Cycling', 'icons8-Regular-Biking', 770, 120, true, true, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'swimming' => [SportProfile::SWIMMING, 'Swimming', 'icons8-Swimming', 743, 130, true, false, false, PaceEnum::SECONDS_PER_100M];
        yield 'rowing' => [SportProfile::ROWING, 'Rowing', 'icons8-Rowing', 510, 120, true, false, false, PaceEnum::SECONDS_PER_500M];
        yield 'hiking' => [SportProfile::HIKING, 'Hiking', 'icons8-Trekking', 340, 100, true, false, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'mountaineering' => [SportProfile::MOUNTAINEERING, 'Bergsteigen', 'icons8-Mountaineering', 540, 120, true, false, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'snowshoeing' => [SportProfile::SNOW_SHOEING, 'Schneeschuh', 'icons8-SnowShoeing', 450, 120, true, false, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'cross-country skiing' => [SportProfile::CROSS_COUNTRY_SKIING, 'Langlauf', 'icons8-CrossCountrySkiing', 500, 115, true, false, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'bouldering' => [SportProfile::BOULDERING, 'Bouldering', 'icons8-Bouldern', 500, 120, false, false, false, PaceEnum::SECONDS_PER_KILOMETER];
        yield 'indoor climbing' => [SportProfile::CLIMBING_INDOOR, 'Climbing Indoor', 'icons8-Climbing', 500, 120, false, false, false, PaceEnum::SECONDS_PER_KILOMETER];
        yield 'strength training' => [SportProfile::STRENGTH_TRAINING, 'Krafttraining', 'icons8-Weightlift', 260, 105, false, false, false, PaceEnum::KILOMETER_PER_HOUR];
        yield 'e-mtb' => [SportProfile::E_MTB_MOUNTAIN, 'E-MTB Berg', 'icons8-Mountain-Biking', 450, 120, true, true, true, PaceEnum::KILOMETER_PER_HOUR];
        yield 'hiit cardio' => [SportProfile::HIIT_CARDIO, 'HIIT Cardio', 'icons8-Pushups', 700, 135, false, false, false, PaceEnum::KILOMETER_PER_HOUR];
    }

    #[DataProvider('sportProfiles')]
    public function testApplyingSportProfilePreservesDefaults(
        int $id,
        string $name,
        string $icon,
        int $calories,
        int $heartRate,
        bool $distances,
        bool $power,
        bool $outside,
        int $paceUnit
    ): void {
        $profile = SportProfileFactory::get($id);
        $this->assertSame($name, $profile->getName(new FakeTranslator()));
        $this->assertFalse($profile->usesShortDisplay());

        $translatedName = 'translated: ' . $name;
        $this->Sport->setDataFrom($profile, $translatedName);

        $this->assertSame($id, $this->Sport->getInternalSportId());
        $this->assertSame($translatedName, $this->Sport->getName());
        $this->assertSame($icon, $this->Sport->getImg());
        $this->assertSame($calories, $this->Sport->getKcal());
        $this->assertSame($heartRate, $this->Sport->getHfavg());
        $this->assertSame($distances, $this->Sport->getDistances());
        $this->assertSame($power, $this->Sport->getPower());
        $this->assertSame($outside, $this->Sport->getOutside());
        $this->assertSame($paceUnit, $this->Sport->getSpeed());
    }

    public function testUnknownSportProfileThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid enum "unknown".');

        SportProfileFactory::get('unknown');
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
}
