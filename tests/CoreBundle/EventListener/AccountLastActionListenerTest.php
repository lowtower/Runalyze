<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\EventListener\AccountLastActionListener;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[Group('default')]
final class AccountLastActionListenerTest extends TestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-06-15 12:00:00 UTC');
    }

    public function testIgnoresSubrequests(): void
    {
        $storage = $this->createMock(TokenStorageInterface::class);
        $storage->expects($this->never())->method('getToken');

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->never())->method('flush');

        new AccountLastActionListener($storage, $manager, $this->clock)->onCoreController($this->event(HttpKernelInterface::SUB_REQUEST));
    }

    public function testIgnoresRequestsWithoutAuthentication(): void
    {
        $storage = $this->createMock(TokenStorageInterface::class);
        $storage->expects($this->once())->method('getToken')->willReturn(null);

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->never())->method('flush');

        new AccountLastActionListener($storage, $manager, $this->clock)->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));
    }

    public function testUpdatesStaleLastAction(): void
    {
        $account = new Account(1_700_000_000);
        $account->setLastAction($this->clock->now()->getTimestamp() - 3600);

        $storage = $this->storageFor($account);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->once())->method('flush');

        new AccountLastActionListener($storage, $manager, $this->clock)->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));

        $this->assertSame($this->clock->now()->getTimestamp(), $account->getLastAction());
    }

    public function testKeepsRecentLastAction(): void
    {
        $account = new Account(1_700_000_000);
        $lastAction = $this->clock->now()->getTimestamp() - 1;
        $account->setLastAction($lastAction);

        $storage = $this->storageFor($account);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->never())->method('flush');

        new AccountLastActionListener($storage, $manager, $this->clock)->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));

        $this->assertSame($lastAction, $account->getLastAction());
    }

    public function testUpdatesOnlyAfterTheExactCutoffAndDoesNotFlushAgainOnTheNextRequest(): void
    {
        $account = new Account(1_700_000_000);
        $now = $this->clock->now()->getTimestamp();
        $account->setLastAction($now - 120);

        $storage = $this->storageFor($account, 3);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->once())->method('flush');

        $listener = new AccountLastActionListener($storage, $manager, $this->clock);
        $listener->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));

        $this->clock->sleep(1);
        $listener->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));

        $this->clock->sleep(1);
        $listener->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));

        $this->assertSame($now + 1, $account->getLastAction());
    }

    public function testIgnoresAuthenticatedUsersThatAreNotAccounts(): void
    {
        $storage = $this->storageFor($this->createStub(UserInterface::class));
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects($this->never())->method('flush');

        new AccountLastActionListener($storage, $manager, $this->clock)->onCoreController($this->event(HttpKernelInterface::MAIN_REQUEST));
    }

    private function storageFor(UserInterface $user, int $requests = 1): TokenStorageInterface
    {
        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->exactly($requests))->method('getUser')->willReturn($user);

        $storage = $this->createMock(TokenStorageInterface::class);
        $storage->expects($this->exactly($requests))->method('getToken')->willReturn($token);

        return $storage;
    }

    private function event(int $requestType): ControllerEvent
    {
        return new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            static fn (): null => null,
            new Request(),
            $requestType
        );
    }
}
