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

#[AsCommand(name: 'runalyze:admin:promote', description: 'Grant administrator rights to an existing activated account.')]
final class PromoteAdministratorCommand extends Command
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
        if (! $account instanceof Account || ! $this->accessManager->promoteForOperator($account)) {
            $output->writeln('<error>Choose an existing activated account.</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>The account has administrator rights.</info>');

        return Command::SUCCESS;
    }
}
