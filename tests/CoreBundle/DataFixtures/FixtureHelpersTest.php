<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DataFixtures;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Profile\Sport\SportProfile;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class FixtureHelpersTest extends AbstractFixturesAwareWebTestCase
{
    public function testIdOfReturnsTheIdOfAPersistedEntity(): void
    {
        $account = $this->getDefaultAccount();

        $this->assertSame($account->getId(), $this->idOf($account));
    }

    public function testIdOfRejectsAnEntityWithoutId(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(Tag::class . ' has no id yet.');

        $this->idOf(new Tag());
    }

    public function testFindExistingReturnsThePersistedEntity(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $this->assertSame($sport, $this->findExisting(Sport::class, $this->idOf($sport)));
    }

    public function testFindExistingRejectsAnUnknownId(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(Sport::class . ' with id 314159 does not exist.');

        $this->findExisting(Sport::class, 314159);
    }

    public function testFindSportOfReturnsTheSportOfTheGivenAccount(): void
    {
        $sport = $this->findSportOf($this->getDefaultAccount(), SportProfile::RUNNING);

        $this->assertSame($this->getDefaultAccountsRunningSport(), $sport);
    }

    public function testFindSportOfRejectsAnUnknownInternalId(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Account "default" has no sport with internal id 314159.');

        $this->findSportOf($this->getDefaultAccount(), 314159);
    }
}
