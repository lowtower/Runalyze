<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Command;

use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'runalyze:admin:promote', description: 'Grant administrator rights to an existing activated account.')]
final class PromoteAdministratorCommand extends Command
{
    public function __construct(
        private readonly AccountRepository $accounts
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
        if (! $account instanceof \Runalyze\Bundle\CoreBundle\Entity\Account || ! $account->isEnabled()) {
            $output->writeln('<error>Choose an existing activated account.</error>');

            return Command::FAILURE;
        }

        if ($account->getRole() !== UserRole::Admin) {
            $this->accounts->save($account->setRole(UserRole::Admin));
        }

        $output->writeln('<info>The account has administrator rights.</info>');

        return Command::SUCCESS;
    }
}
