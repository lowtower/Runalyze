<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountAccessEvent;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class AccountRepositoryTest extends AbstractRepositoryTestCase
{
    protected AccountRepository $AccountRepository;

    protected function setUp(): void
    {
        $this->FixtureClasses = [];

        parent::setUp();

        $this->AccountRepository = $this->getEntityManager()
            ->getRepository(Account::class);
    }

    protected function getNewAccount(string $username, string $mail = ''): Account
    {
        if ($mail === '') {
            $mail = $username . '@test.com';
        }

        return new Account(1_700_000_000)
            ->setUsername($username)
            ->setMail($mail)
            ->setPassword('');
    }

    protected function persistAccounts(Account ...$accounts): void
    {
        foreach ($accounts as $account) {
            $this->getEntityManager()->persist($account);
        }

        $this->getEntityManager()->flush();
    }

    public function testAdministrationCounts(): void
    {
        $before = $this->AccountRepository->countForAdministration(2_000, 1_000);
        $this->persistAccounts(
            $this->getNewAccount('count-old')->setRegisterdate(999)->setLastaction(1_999),
            $this->getNewAccount('count-recent')->setRegisterdate(1_000)->setLastaction(2_000),
            $this->getNewAccount('count-never-active'),
            $this->getNewAccount('count-pending')->setRegisterdate(999)->setActivationHash('hash'),
            $this->getNewAccount('count-pending-suspended')->setRegisterdate(999)->setActivationHash('hash')->setSuspended(true),
            $this->getNewAccount('count-suspended')->setRegisterdate(999)->setLastAction(1_999)
                ->setSuspended(true)
        );

        $this->getEntityManager()->createQuery('UPDATE ' . Account::class . ' u SET u.registerdate = NULL, u.lastaction = NULL WHERE u.username = :username')
            ->execute([
                'username' => 'count-never-active',
            ]);

        $after = $this->AccountRepository->countForAdministration(2_000, 1_000);

        $this->assertSame([
            'total' => 6,
            'recentlyActive' => 1,
            'recentlyRegistered' => 1,
            'pending' => 2,
            'suspended' => 1,
        ], array_combine(array_keys($after), array_map(static fn (int $new, int $old): int => $new - $old, $after, $before)));
        $this->assertCount($after['pending'], $this->AccountRepository->findAdministrationRows('', null, 'pending', 0, 100));
        $this->assertCount($after['suspended'], $this->AccountRepository->findAdministrationRows('', null, 'suspended', 0, 100));
    }

    public function testCountsAreZeroWithoutAccounts(): void
    {
        $this->getEntityManager()->createQuery('DELETE FROM ' . Account::class)->execute();

        $this->assertSame([
            'total' => 0,
            'recentlyActive' => 0,
            'recentlyRegistered' => 0,
            'pending' => 0,
            'suspended' => 0,
        ], $this->AccountRepository->countForAdministration(0, 0));
    }

    public function testLoadingUnknownUser(): void
    {
        $this->assertNull($this->AccountRepository->loadUserByUsername('foobar'));
    }

    public function testLoadingSimpleUser(): void
    {
        $this->persistAccounts($this->getNewAccount('foobar', 'foo@bar.com'));

        $accountInRepository = $this->AccountRepository->loadUserByUsername('foobar');

        $this->assertInstanceOf(Account::class, $accountInRepository);
        $this->assertSame('foobar', $accountInRepository->getUsername());
        $this->assertEquals($accountInRepository, $this->AccountRepository->loadUserByUsername('foo@bar.com'));
    }

    public function testPasswordUpgradeIgnoresOtherUserTypesWithoutFlushing(): void
    {
        $account = $this->getNewAccount('password-upgrade')->setPassword('original-hash');
        $this->persistAccounts($account);
        $account->setPassword('pending-hash');

        $this->AccountRepository->upgradePassword(
            $this->createStub(PasswordAuthenticatedUserInterface::class),
            'new-hash'
        );

        $this->getEntityManager()->clear();

        $reloaded = $this->AccountRepository->loadUserByUsername('password-upgrade');
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame('original-hash', $reloaded->getPassword());
    }

    public function testFindingByUsernameDoesNotMatchByMail(): void
    {
        $account = $this->getNewAccount('uniqueuser', 'unique-mail@test.com');
        $this->persistAccounts($account);

        $found = $this->AccountRepository->findForUsername('uniqueuser');

        $this->assertInstanceOf(Account::class, $found);
        $this->assertEquals($account->getId(), $found->getId());
        $this->assertNull($this->AccountRepository->findForUsername('unknownuser'));
        $this->assertNull($this->AccountRepository->findForUsername('unique-mail@test.com'));
    }

    public function testExistsOneWith(): void
    {
        $this->persistAccounts($this->getNewAccount('existsuser'));

        $this->assertTrue($this->AccountRepository->existsOneWith([
            'username' => 'existsuser',
        ]));
        $this->assertFalse($this->AccountRepository->existsOneWith([
            'username' => 'doesnotexist',
        ]));
    }

    public function testNumberOfActivatedUsers(): void
    {
        $activeAccounts = $this->AccountRepository->getAmountOfActivatedUsers(false);
        $activatedAccountNames = ['foo', 'bar', 'baz'];
        $accountsToPersist = array_map(
            fn (string $name): Account => $this->getNewAccount($name),
            $activatedAccountNames
        );
        $accountsToPersist[] = $this->getNewAccount('foobar')->setActivationHash(bin2hex(random_bytes(16)));

        $this->persistAccounts(...$accountsToPersist);

        $this->assertSame($activeAccounts + 3, $this->AccountRepository->getAmountOfActivatedUsers(false));
    }

    public function testDeletingNonActivatedUsers(): void
    {
        $clock = new MockClock('2026-03-30 10:00:00 Europe/Berlin');
        $registry = self::getContainer()->get('doctrine');
        $this->assertInstanceOf(ManagerRegistry::class, $registry);
        $repository = new AccountRepository($registry, $clock);
        $cutoff = $clock->now()->getTimestamp() - 7 * 86400;

        $expired = $this->getNewAccount('expired')
            ->setActivationHash(bin2hex(random_bytes(16)))
            ->setRegisterdate($cutoff - 1);
        $atCutoff = $this->getNewAccount('at_cutoff')
            ->setActivationHash(bin2hex(random_bytes(16)))
            ->setRegisterdate($cutoff);
        $recent = $this->getNewAccount('recent')
            ->setActivationHash(bin2hex(random_bytes(16)))
            ->setRegisterdate($cutoff + 1);
        $activated = $this->getNewAccount('activated')
            ->setRegisterdate($cutoff - 1);
        $suspended = $this->getNewAccount('suspended')
            ->setSuspended(true)
            ->setRegisterdate($cutoff - 1);

        $this->persistAccounts($expired, $atCutoff, $recent, $activated, $suspended);

        $this->assertSame([$expired->getId()], array_map(intval(...), $repository->deleteNotActivatedAccounts(7)));
        $this->assertNull($repository->loadUserByUsername('expired'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('at_cutoff'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('recent'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('activated'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('suspended'));

        $clock->sleep(1);

        $this->assertSame([$atCutoff->getId()], array_map(intval(...), $repository->deleteNotActivatedAccounts(7)));
        $this->assertNull($repository->loadUserByUsername('at_cutoff'));
        $this->assertEqualsCanonicalizing(
            [$recent->getId(), $activated->getId(), $suspended->getId()],
            array_map(
                static fn (Account $account): ?int => $account->getId(),
                $repository->findBy([
                    'username' => ['recent', 'activated', 'suspended'],
                ])
            )
        );
    }

    public function testResendingTheActivationMailRestartsThePeriod(): void
    {
        $clock = new MockClock('2026-03-30 10:00:00 Europe/Berlin');
        $registry = self::getContainer()->get('doctrine');
        $this->assertInstanceOf(ManagerRegistry::class, $registry);
        $repository = new AccountRepository($registry, $clock);
        $cutoff = $clock->now()->getTimestamp() - 7 * 86400;

        $accounts = [];
        foreach (['resent', 'resent_long_ago', 'other_event', 'resent_twice'] as $name) {
            $accounts[$name] = $this->getNewAccount($name)
                ->setActivationHash(bin2hex(random_bytes(16)))
                ->setRegisterdate($cutoff - 86400);
        }

        $this->persistAccounts(...array_values($accounts));
        foreach ([
            ['resent', AccountAccessEvent::ACTION_ACTIVATION_RESENT, $cutoff],
            ['resent_long_ago', AccountAccessEvent::ACTION_ACTIVATION_RESENT, $cutoff - 1],
            ['other_event', AccountAccessEvent::ACTION_RESTORED, $cutoff],
            ['resent_twice', AccountAccessEvent::ACTION_ACTIVATION_RESENT, $cutoff - 1],
            ['resent_twice', AccountAccessEvent::ACTION_ACTIVATION_RESENT, $cutoff + 1],
        ] as [$name, $action, $createdAt]) {
            $this->getEntityManager()->persist(new AccountAccessEvent((int) $accounts[$name]->getId(), 1, $action, $createdAt));
        }

        $this->getEntityManager()->flush();

        $this->assertEqualsCanonicalizing(
            [$accounts['resent_long_ago']->getId(), $accounts['other_event']->getId()],
            array_map(intval(...), $repository->deleteNotActivatedAccounts(7))
        );
        $this->assertNull($repository->loadUserByUsername('resent_long_ago'));
        $this->assertNull($repository->loadUserByUsername('other_event'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('resent'));
        $this->assertInstanceOf(Account::class, $repository->loadUserByUsername('resent_twice'));

        $clock->sleep(1);

        $this->assertSame([$accounts['resent']->getId()], array_map(intval(...), $repository->deleteNotActivatedAccounts(7)));
        $this->assertSame(1, $repository->count([
            'username' => 'resent_twice',
        ]));
    }

    public function testActivatedAccountWithEmptyHashIsNotDeleted(): void
    {
        $account = $this->getNewAccount('empty_hash')
            ->setActivationHash('')
            ->setRegisterdate(1);
        $this->persistAccounts($account);

        $this->assertTrue($account->isEnabled());
        $this->assertSame([], $this->AccountRepository->deleteNotActivatedAccounts(7));
        $this->assertInstanceOf(Account::class, $this->AccountRepository->loadUserByUsername('empty_hash'));
    }

    public function testDeletingByHash(): void
    {
        $deletionHash = bin2hex(random_bytes(16));
        $this->persistAccounts(
            $this->getNewAccount('foo')
                ->setDeletionHash($deletionHash),
            $this->getNewAccount('bar')
        );

        $this->assertFalse($this->AccountRepository->deleteByHash('unknownHash'));
        $this->assertTrue($this->AccountRepository->deleteByHash($deletionHash));
        $this->assertNull($this->AccountRepository->loadUserByUsername('foo'));
        $this->assertInstanceOf(Account::class, $this->AccountRepository->loadUserByUsername('bar'));
    }

    public function testActivatingByHash(): void
    {
        $fooAccount = $this->getNewAccount('foo')
            ->setNewActivationHash();
        $activationHash = $fooAccount->getActivationHash();
        $this->assertNotNull($activationHash);

        $this->AccountRepository->save($fooAccount);

        $this->assertFalse($this->AccountRepository->activateByHash('unknownHash'));
        $this->assertTrue($this->AccountRepository->activateByHash($activationHash));
        $this->assertNull($fooAccount->getActivationHash());

        $this->getEntityManager()
            ->clear();

        $reloaded = $this->AccountRepository->find($fooAccount->getId());

        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNull($reloaded->getActivationHash());
    }

    public function testFindingByLanguage(): void
    {
        $english1 = $this->getNewAccount('en1')
            ->setLanguage('en');
        $english2 = $this->getNewAccount('en2')
            ->setLanguage('en');
        $german = $this->getNewAccount('de')
            ->setLanguage('de');
        $swedish = $this->getNewAccount('sv')
            ->setLanguage('sv');

        $this->persistAccounts($english1, $english2, $german, $swedish);

        $this->assertEqualsCanonicalizing(
            [$english1->getId(), $english2->getId()],
            $this->AccountRepository->findAllByLanguage('en')
        );
        $this->assertEqualsCanonicalizing(
            [$english1->getId(), $english2->getId(), $german->getId()],
            $this->AccountRepository->findAllByLanguage(['en', 'de'])
        );
        $this->assertEqualsCanonicalizing(
            [$swedish->getId()],
            $this->AccountRepository->findAllByLanguage(['en', 'de'], true)
        );
        $this->assertEqualsCanonicalizing(
            [$german->getId(), $swedish->getId()],
            $this->AccountRepository->findAllByLanguage('en', true)
        );
    }

    public function testFindingByLanguageWithEmptyArrayReturnsAllAccounts(): void
    {
        $english = $this->getNewAccount('en-all')
            ->setLanguage('en');
        $german = $this->getNewAccount('de-all')
            ->setLanguage('de');

        $this->persistAccounts($english, $german);

        $this->assertEqualsCanonicalizing(
            [$english->getId(), $german->getId()],
            $this->AccountRepository->findAllByLanguage([])
        );
    }
}
