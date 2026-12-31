<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Installation\ApplicationUpdater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class UpdateCommand
{
    public function __construct(
        private ApplicationUpdater $updater,
    ) {}

    #[AsCommand(name: 'runalyze:update', description: 'Apply database migrations and prepare Messenger transports after updating the code.')]
    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[Option(description: 'List the migration status without executing migrations or setting up transports.')]
        bool $dryRun = false,
    ): int {
        if ($dryRun) {
            $output->writeln('<info>Preview only. No changes were made.</info>');

            return $this->updater->preview($output);
        }

        if ($input->isInteractive() && ! new SymfonyStyle($input, $output)->confirm(
            'Have you verified a backup and paused writes and background jobs? Proceed with the application update?',
            false
        )) {
            $output->writeln('<info>Update cancelled. No changes were made.</info>');

            return Command::FAILURE;
        }

        $result = $this->updater->update($output);
        if ($result === null) {
            $output->writeln('<error>A database update is already running.</error>');

            return Command::FAILURE;
        }

        return $result;
    }
}
