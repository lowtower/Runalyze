<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Installation\InstallationFailed;
use App\Component\Installation\InstallationRequirements;
use App\Console\InstallationOutput;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

final readonly class InstallCheckCommand
{
    public function __construct(
        private InstallationRequirements $requirements,
    ) {}

    #[AsCommand(name: 'runalyze:install:check', description: 'Check requirements for installing RUNALYZE.')]
    public function __invoke(OutputInterface $output): int
    {
        try {
            $report = $this->requirements->check();
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return Command::FAILURE;
        }
        InstallationOutput::writeRequirements($output, $report);

        return $report->canInstall() ? Command::SUCCESS : Command::FAILURE;
    }
}
