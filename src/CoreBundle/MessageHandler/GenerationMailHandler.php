<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\MessageHandler;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GenerationMailHandler
{
    public function __construct(
        private AccountRepository $accounts,
        private AccountMailer $mailer
    ) {}

    public function __invoke(BackupReadyMail|PosterReadyMail $message): void
    {
        $account = $this->accounts->find($message->accountId);
        if (! $account instanceof Account) {
            return;
        }

        if ($message instanceof PosterReadyMail) {
            $this->mailer->sendPosterGeneratedTo($account, $message->state);
        } else {
            $this->mailer->sendBackupGeneratedTo($account);
        }
    }
}
