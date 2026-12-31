<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Installation\InstallationFailed;
use App\Component\Installation\InstallationFiles;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'runalyze:install:filesystem', description: 'Setup RUNALYZE file system.')]
final class InstallFilesystemCommand extends Command
{
    public function __construct(
        private readonly InstallationFiles $files,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Setup RUNALYZE file system...</info>');
        $output->writeln('  <info>Copying .htaccess.dist to .htaccess if missing ...</info>');

        try {
            $this->files->installHtaccess();
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>... done.</info>');

        return Command::SUCCESS;
    }
}
