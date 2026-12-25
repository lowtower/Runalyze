<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Translation\LocaleSwitcher;

final readonly class ActivationMailSender
{
    public function __construct(
        private AccountMailer $mailer,
        private LocaleSwitcher $localeSwitcher,
        private AccountAccessManager $accessManager,
    ) {}

    /**
     * Sends the activation link again, in the language of the account instead of the one of the administrator.
     *
     * The link stays the same, so mails that were sent before keep working.
     *
     * @return bool false if the account cannot be activated by mail
     *
     * @throws RfcComplianceException if the mail address of the account is invalid
     * @throws TransportExceptionInterface
     */
    public function resend(Account $target, Account $actor): bool
    {
        if ($target->isActivated() || $target->isSuspended()) {
            return false;
        }

        $this->localeSwitcher->runWithLocale(
            $target->getLanguage() ?: $this->localeSwitcher->getLocale(),
            fn () => $this->mailer->sendActivationLinkTo($target)
        );
        $this->accessManager->recordActivationMail($target, $actor);

        return true;
    }
}
