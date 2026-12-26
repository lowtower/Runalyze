<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DataFixtures;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;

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
        $sport = $this->findSportOf($this->getDefaultAccount(), InternalSport::Running);

        $this->assertSame($this->getDefaultAccountsRunningSport(), $sport);
    }

    public function testFindSportOfRejectsAnUnknownInternalId(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Account "default" has no sport with internal id 4.');

        $this->findSportOf($this->getDefaultAccount(), InternalSport::Rowing);
    }

    public function testFindPluginOfReturnsThePluginOfTheGivenAccount(): void
    {
        $plugin = $this->findPluginOf($this->getDefaultAccount(), 'RunalyzePluginStat_Analyse');

        $this->assertSame('RunalyzePluginStat_Analyse', $plugin->getKey());
        $this->assertSame($this->getDefaultAccount(), $plugin->getAccount());
    }

    public function testFindPluginOfRejectsAnUnknownKey(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Account "default" has no plugin "Unknown".');

        $this->findPluginOf($this->getDefaultAccount(), 'Unknown');
    }

    public function testFindFreshDiscardsUnsavedChanges(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();
        $name = $sport->getName();
        $sport->setName('Unsaved name');

        $this->assertSame($name, $this->findFresh(Sport::class, $this->idOf($sport))?->getName());
    }

    public function testFindFreshReturnsNullForAnUnknownId(): void
    {
        $this->assertNotInstanceOf(Sport::class, $this->findFresh(Sport::class, 314159));
    }

    public function testRegisterUniqueAccountCreatesDistinctAccounts(): void
    {
        $first = $this->registerUniqueAccount();
        $second = $this->registerUniqueAccount(role: UserRole::Admin, requiresActivation: true);

        $this->assertNotSame($first->getUsername(), $second->getUsername());
        $this->assertNull($first->getActivationHash());
        $this->assertNotNull($second->getActivationHash());
        $this->assertSame(UserRole::User, $first->getRole());
        $this->assertSame(UserRole::Admin, $second->getRole());
    }
}
