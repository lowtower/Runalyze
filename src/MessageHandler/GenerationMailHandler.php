<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Account;
use App\Message\BackupReadyMail;
use App\Message\PosterReadyMail;
use App\Repository\AccountRepository;
use App\Services\AccountMailer;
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
