<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Installation\DatabaseInitializer;
use App\Component\Installation\InstallationFailed;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

final readonly class InstallDatabaseCommand
{
    public function __construct(
        private DatabaseInitializer $initializer,
    ) {}

    #[AsCommand(name: 'runalyze:install:database', description: 'Set up the RUNALYZE database.')]
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Prepare first administrator setup on an empty database.')]
        bool $prepareAdmin = false,
    ): int {
        try {
            $this->initializer->initialize($prepareAdmin);
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>Database has been successfully initialized.</info>');

        return Command::SUCCESS;
    }
}
