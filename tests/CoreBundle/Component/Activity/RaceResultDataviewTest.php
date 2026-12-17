<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDataview;
use Runalyze\Configuration;
use Runalyze\Model\RaceResult\Entity;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class RaceResultDataviewTest extends TestCase
{
    public function testOfficialTimeAndPlacementsWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $view = new RaceResultDataview(new Entity([
                Entity::OFFICIAL_TIME => 2400,
                Entity::PLACE_TOTAL => 10,
                Entity::PARTICIPANTS_TOTAL => 200,
                Entity::PLACE_AGECLASS => 2,
                Entity::PARTICIPANTS_AGECLASS => 20,
                Entity::PLACE_GENDER => 5,
                Entity::PARTICIPANTS_GENDER => 100,
            ]), $translator);

            $this->assertSame('40:00', $view->officialTime()->string());
            $this->assertSame('10. of 200', $view->placementTotalWithParticipants());
            $this->assertSame('2. of 20', $view->placementAgeClassWithParticipants());
            $this->assertSame('5. of 100', $view->placementGenderWithParticipants());
            $this->assertSame('<span rel="tooltip" title="of 200 overall (first 5%)">10.</span>', $view->placementTotalWithTooltip());
            $this->assertSame('<span rel="tooltip" title="of 20 in your age group (first 10%)">2.</span>', $view->placementAgeClassWithTooltip());
            $this->assertSame('<span rel="tooltip" title="of 100 men/women (first 5%)">5.</span>', $view->placementGenderWithTooltip());
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testTooltipHandlesMissingPlaceOrParticipantCount(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame('-', RaceResultDataview::placementWithTooltip($translator, null, 100, 'of %u overall'));
        $this->assertSame('unknown', RaceResultDataview::placementWithTooltip($translator, null, null, 'of %u overall', 'unknown'));
        $this->assertSame('7.', RaceResultDataview::placementWithTooltip($translator, 7, null, 'of %u overall'));
        $this->assertSame('7.', RaceResultDataview::placementWithTooltip($translator, 7, 0, 'of %u overall'));
    }
}
