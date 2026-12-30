<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Account\FirstAdministrator;
use App\Component\Installation\InstallationFailed;
use App\Console\FirstAdministratorInput;
use InvalidArgumentException;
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
        private readonly FirstAdministratorInput $administratorInput,
        #[Autowire(param: 'app.locale')]
        private readonly string $locale,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        FirstAdministratorInput::configure($this);
        $this->addOption('validate-only', null, InputOption::VALUE_NONE, 'Validate the credentials before preparing the database.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $account = $this->administratorInput->read($input);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::INVALID;
        }

        if ($input->getOption('validate-only')) {
            return Command::SUCCESS;
        }

        try {
            if (! $this->firstAdministrator->isPending() || ! $this->firstAdministrator->create($account, $this->locale)) {
                $output->writeln('<error>First administrator setup is not pending.</error>');

                return Command::FAILURE;
            }
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>The first administrator is ready to sign in.</info>');

        return Command::SUCCESS;
    }
}
