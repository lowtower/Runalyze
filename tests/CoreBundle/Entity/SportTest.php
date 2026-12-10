<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use InvalidArgumentException;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Profile\Sport\AbstractSport;
use Runalyze\Profile\Sport\Generic;
use Runalyze\Profile\Sport\Running;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SportTest extends \PHPUnit\Framework\TestCase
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
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            foreach (SportProfile::getEnum() as $id) {
                $this->Sport->setInternalSportId($id);
                $profile = $this->Sport->getInternalSport();
                $this->assertInstanceOf(AbstractSport::class, $profile);

                $this->assertSame($id, $profile->getInternalProfileEnum());
                $this->assertSame($id === SportProfile::RUNNING, $profile->isRunning());
                $this->assertSame(in_array($id, [SportProfile::CYCLING, SportProfile::E_MTB_MOUNTAIN], true), $profile->isCycling());
                $this->assertSame($id === SportProfile::SWIMMING, $profile->isSwimming());
            }

            $this->assertSame('Running', new Running(new FakeTranslator())->getName());
            $this->assertFalse(TranslatorRegistry::has());

            $profile = new Running();
            TranslatorRegistry::set(new FakeTranslator());

            $this->assertSame('Running', $profile->getName());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testAllSportProfilesCanBeTranslatedWithoutRegisteredTranslator(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        TranslatorRegistry::reset();

        try {
            $translator = new FakeTranslator();
            $choices = SportProfile::getChoices($translator);
            $this->assertCount(count(SportProfile::getEnum()), $choices);
            $this->assertSame(SportProfile::RUNNING, $choices['Running']);

            foreach (SportProfile::getEnum() as $id) {
                $profile = SportProfile::get((string) $id, $translator);
                $this->assertSame($id, $profile->getInternalProfileEnum());
                $this->assertSame($id, $choices[$profile->getName()]);
            }

            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testUnknownSportProfileThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SportProfile::get('unknown', new FakeTranslator());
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
