<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Configuration;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ConfigurationManagerTest extends TestCase
{
    private function setAccountId(Account $account, int $id): void
    {
        $property = new ReflectionProperty($account, 'id');
        $property->setValue($account, $id);
    }

    private function createLoggedInTokenStorage(Account $user): TokenStorage
    {
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main'));

        return $tokenStorage;
    }

    public function testEmptyList(): void
    {
        /** @var ConfRepository&MockObject $repository */
        $repository = $this->getConfRepositoryMock([]);
        $manager = new ConfigurationManager($repository, new TokenStorage(), new FakeTranslator());
        $list = $manager->getList(new Account(1_700_000_000));

        $this->assertEquals('metric', $list->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testSimpleList(): void
    {
        $existingConf = new Conf();
        $existingConf->setCategory('general');
        $existingConf->setKey('DISTANCE_UNIT_SYSTEM');
        $existingConf->setValue('imperial');

        /** @var ConfRepository&MockObject $repository */
        $repository = $this->getConfRepositoryMock([$existingConf]);
        $manager = new ConfigurationManager($repository, new TokenStorage(), new FakeTranslator());
        $list = $manager->getList(new Account(1_700_000_000));

        $this->assertEquals('imperial', $list->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testInvalidStoredNumbersUseTheirDefaultValues(): void
    {
        $repository = $this->getConfRepositoryMock([
            new Conf()->setCategory('trimp')->setKey('CTL_DAYS')->setValue('-1'),
            new Conf()->setCategory('basic-endurance')->setKey('BE_DAYS_FOR_LONGJOGS')->setValue('abc'),
        ]);
        $list = new ConfigurationManager($repository, new TokenStorage(), new FakeTranslator())->getList(new Account(1_700_000_000));

        $this->assertSame('42', $list->get('trimp.CTL_DAYS'));
        $this->assertSame(70, $list->getBasicEndurance()->getDaysToConsiderForLongJogs());
    }

    public function testGetListWithNullAccountAndNoLoggedInUserNeverQueriesRepository(): void
    {
        /** @var ConfRepository&MockObject $repository */
        $repository = $this->getConfRepositoryMockExpectingCalls([], 0);
        $manager = new ConfigurationManager($repository, new TokenStorage(), new FakeTranslator());

        $list = $manager->getList();

        $this->assertEquals('metric', $list->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testConfigurationAccess(): void
    {
        $account = new Account(1_700_000_000);
        $this->setAccountId($account, 5);

        $repository = $this->getConfRepositoryMockExpectingCalls([], 1);
        $tokenStorage = $this->createLoggedInTokenStorage($account);
        $manager = new ConfigurationManager($repository, $tokenStorage, new FakeTranslator());
        $list = $manager->getList();

        $this->assertSame('metric', $list->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame($list, $manager->getList($account));

        $tokenStorage->setToken(null);
        $guestList = $manager->getList();
        $this->assertNotSame($list, $guestList);
        $this->assertSame('metric', $guestList->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testGetListForOwnAccountCachesResultAcrossCallsIncludingNullAccount(): void
    {
        $user = new Account(1_700_000_000);
        $this->setAccountId($user, 5);

        /** @var ConfRepository&MockObject $repository */
        $repository = $this->getConfRepositoryMockExpectingCalls([], 1);
        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($user), new FakeTranslator());

        $firstCall = $manager->getList($user);
        $secondCall = $manager->getList();

        $this->assertSame($firstCall, $secondCall, 'both calls must resolve to the identical cached instance');
    }

    public function testCurrentConfigurationFollowsAccountSwitchAndLogout(): void
    {
        $firstAccount = new Account(1_700_000_000);
        $this->setAccountId($firstAccount, 5);
        $secondAccount = new Account(1_700_000_000);
        $this->setAccountId($secondAccount, 99);

        $imperial = new Conf();
        $imperial->setCategory('general');
        $imperial->setKey('DISTANCE_UNIT_SYSTEM');
        $imperial->setValue('imperial');

        $repository = $this->createMock(ConfRepository::class);
        $repository->expects($this->exactly(2))
            ->method('findForAccount')
            ->willReturnMap([
                [$firstAccount, []],
                [$secondAccount, [$imperial]],
            ]);

        $tokenStorage = $this->createLoggedInTokenStorage($firstAccount);
        $manager = new ConfigurationManager($repository, $tokenStorage, new FakeTranslator());
        $first = $manager->getList();

        $tokenStorage->setToken(new UsernamePasswordToken($secondAccount, 'main'));
        $second = $manager->getList($secondAccount);

        $tokenStorage->setToken(null);
        $guest = $manager->getList();

        $this->assertSame('metric', $first->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame('imperial', $second->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame('metric', $guest->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testDistinctAccountsWithoutAnIdDoNotShareConfiguration(): void
    {
        $currentAccount = new Account(1_700_000_000);
        $otherAccount = new Account(1_700_000_000);

        $repository = $this->getConfRepositoryMockExpectingCalls([], 2);
        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($currentAccount), new FakeTranslator());

        $currentList = $manager->getList($currentAccount);
        $otherList = $manager->getList($otherAccount);

        $this->assertNotSame($currentList, $otherList);
        $this->assertSame($currentList, $manager->getList());
    }

    public function testGetListForDifferentAccountIsNeverCachedAndAlwaysQueriesRepository(): void
    {
        $loggedInUser = new Account(1_700_000_000);
        $this->setAccountId($loggedInUser, 5);

        $otherAccount = new Account(1_700_000_000);
        $this->setAccountId($otherAccount, 99);

        /** @var ConfRepository&MockObject $repository */
        $repository = $this->getConfRepositoryMockExpectingCalls([], 2);
        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($loggedInUser), new FakeTranslator());

        $firstCall = $manager->getList($otherAccount);
        $secondCall = $manager->getList($otherAccount);

        $this->assertNotSame($firstCall, $secondCall, 'each call for a non-current-user account must construct a fresh instance');
    }

    public function testCategoryUpdatePersistsForTheAccountAndRefreshesTheCachedList(): void
    {
        $user = new Account(1_700_000_000);
        $this->setAccountId($user, 5);

        $repository = $this->createMock(ConfRepository::class);
        $repository->expects($this->once())
            ->method('findForAccount')
            ->with($user)
            ->willReturn([]);
        $repository->expects($this->once())
            ->method('updateOrInsert')
            ->with($user, 'general', 'DISTANCE_UNIT_SYSTEM', 'imperial')
            ->willReturn(new Conf());

        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($user), new FakeTranslator());
        $updater = new ConfigurationUpdater($repository, $manager);
        $list = $manager->getList($user);
        $general = $list->getGeneral();

        $this->assertSame('metric', $list->getDataForPrefix('general')['DISTANCE_UNIT_SYSTEM']);
        $updater->updateInCategoryConfiguration($user, 'general', 'DISTANCE_UNIT_SYSTEM', 'imperial');

        $this->assertSame($list, $manager->getList($user));
        $this->assertSame('imperial', $list->getDataForPrefix('general')['DISTANCE_UNIT_SYSTEM']);
        $this->assertTrue($general->getDistanceUnitSystem()->isImperial());
    }

    public function testResetReloadsConfigurationEvenWhenTheAccountDoesNotChange(): void
    {
        $account = new Account(1_700_000_000);
        $this->setAccountId($account, 5);

        $imperial = new Conf();
        $imperial->setCategory('general');
        $imperial->setKey('DISTANCE_UNIT_SYSTEM');
        $imperial->setValue('imperial');

        $repository = $this->createMock(ConfRepository::class);
        $repository->expects($this->exactly(2))
            ->method('findForAccount')
            ->with($account)
            ->willReturnOnConsecutiveCalls([], [$imperial]);

        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($account), new FakeTranslator());
        $before = $manager->getList();

        $this->assertSame('metric', $before->get('general.DISTANCE_UNIT_SYSTEM'));

        $manager->reset();

        $after = $manager->getList();
        $this->assertNotSame($before, $after);
        $this->assertSame('imperial', $after->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame($after, $manager->getList());
    }

    public function testResetToDefaultsReloadsCurrentConfiguration(): void
    {
        $user = new Account(1_700_000_000);
        $this->setAccountId($user, 5);

        $location = new Conf();
        $location->setCategory('activity-form');
        $location->setKey('PLZ');
        $location->setValue('12345');

        $repository = $this->createMock(ConfRepository::class);
        $repository->expects($this->exactly(2))
            ->method('findForAccount')
            ->with($user)
            ->willReturnOnConsecutiveCalls([$location], []);
        $repository->expects($this->once())
            ->method('deleteAllForAccountExceptGeneralAndData')
            ->with($user)
            ->willReturn(1);

        $manager = new ConfigurationManager($repository, $this->createLoggedInTokenStorage($user), new FakeTranslator());
        $updater = new ConfigurationUpdater($repository, $manager);
        $beforeReset = $manager->getList();

        $this->assertSame('12345', $beforeReset->getActivityForm()->getDefaultLocationForWeatherForecast());

        $updater->resetToDefaults($user);

        $afterReset = $manager->getList();

        $this->assertNotSame($beforeReset, $afterReset);
        $this->assertSame('', $afterReset->getActivityForm()->getDefaultLocationForWeatherForecast());
        $this->assertSame($afterReset, $manager->getList());
    }

    /**
     * @param Conf[] $existingData
     */
    protected function getConfRepositoryMock(array $existingData = []): ConfRepository
    {
        /** @var ConfRepository&MockObject $repository */
        $repository = $this
            ->getMockBuilder(ConfRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findForAccount'])
            ->getMock();

        $repository
            ->expects($this->once())
            ->method('findForAccount')
            ->willReturn($existingData);

        return $repository;
    }

    /**
     * @param Conf[] $existingData
     */
    protected function getConfRepositoryMockExpectingCalls(array $existingData, int $expectedCallCount): ConfRepository
    {
        /** @var ConfRepository&MockObject $repository */
        $repository = $this
            ->getMockBuilder(ConfRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findForAccount'])
            ->getMock();

        $repository
            ->expects($this->exactly($expectedCallCount))
            ->method('findForAccount')
            ->willReturn($existingData);

        return $repository;
    }
}
