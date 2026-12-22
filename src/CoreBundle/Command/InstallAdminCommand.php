<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Command;

use Runalyze\Bundle\CoreBundle\Component\Account\FirstAdministrator;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'runalyze:install:admin', description: 'Create the first administrator for a fresh installation.')]
final class InstallAdminCommand extends Command
{
    public function __construct(
        private readonly FirstAdministrator $firstAdministrator,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.locale')]
        private readonly string $locale,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('username', null, InputOption::VALUE_REQUIRED)
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('password-file', null, InputOption::VALUE_REQUIRED, 'Path to a file containing the administrator password.')
            ->addOption('validate-only', null, InputOption::VALUE_NONE, 'Validate the credentials before preparing the database.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getOption('password-file');
        if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
            $output->writeln('<error>Provide a readable administrator password file.</error>');

            return Command::INVALID;
        }

        $password = @file_get_contents($file, false, null, 0, 75);
        $username = $input->getOption('username');
        $email = $input->getOption('email');
        if ($password === false || ! is_string($username) || ! is_string($email)) {
            $output->writeln('<error>Provide the administrator username, email and password file.</error>');

            return Command::INVALID;
        }

        $account = new Account($this->clock->now()->getTimestamp())
            ->setUsername(trim($username))
            ->setMail(trim($email))
            ->setPlainPassword(preg_replace('/\\r?\\n\\z/', '', $password) ?? $password);

        if (! $this->firstAdministrator->acceptsCredentials($account)) {
            $output->writeln('<error>Invalid administrator username, email or password. Passwords must contain at least 8 characters and at most 72 bytes.</error>');

            return Command::INVALID;
        }

        if ($input->getOption('validate-only')) {
            return Command::SUCCESS;
        }

        if (! $this->firstAdministrator->isPending() || ! $this->firstAdministrator->create($account, $this->locale)) {
            $output->writeln('<error>First administrator setup is not pending.</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>The first administrator is ready to sign in.</info>');

        return Command::SUCCESS;
    }
}
