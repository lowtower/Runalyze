<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Account\AccountAccessManager;
use App\Entity\Account;
use App\Repository\AccountRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'runalyze:account:disable-two-factor', description: 'Disable two-factor authentication for an account that lost its device and recovery codes.')]
final class DisableTwoFactorCommand extends Command
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly AccountAccessManager $accessManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = $input->getArgument('username');
        $account = is_string($username) ? $this->accounts->findForUsername($username) : null;
        if (! $account instanceof Account) {
            $output->writeln('<error>Choose an existing account.</error>');

            return Command::FAILURE;
        }

        $output->writeln($this->accessManager->disableTwoFactorForOperator($account)
            ? '<info>Two-factor authentication has been disabled.</info>'
            : '<info>Two-factor authentication was not enabled.</info>');

        return Command::SUCCESS;
    }
}
