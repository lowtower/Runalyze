<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class AccountLastActionListener
{
    public function __construct(
        private readonly TokenStorageInterface $token,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock
    ) {}

    /**
     * Update the user "lastaction" on each request
     */
    #[AsEventListener(event: 'kernel.controller')]
    public function onCoreController(ControllerEvent $event): void
    {
        if ($event->getRequestType() !== HttpKernel::MAIN_REQUEST) {
            return;
        }

        $account = $this->token->getToken()?->getUser();

        if (! $account instanceof Account) {
            return;
        }

        $now = $this->clock->now()->getTimestamp();

        if ($account->getLastAction() < strtotime('2 minutes ago', $now)) {
            $account->setLastAction($now);
            $this->em->flush();
        }
    }
}
