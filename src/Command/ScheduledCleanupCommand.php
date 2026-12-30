<?php

declare(strict_types=1);

namespace App\Command;

use App\Console\ConsoleCommandRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;

final readonly class ScheduledCleanupCommand
{
    public function __construct(
        private ConsoleCommandRunner $runner
    ) {}

    #[AsCommand(name: 'runalyze:cleanup', description: 'Run the scheduled cleanup jobs.')]
    public function __invoke(OutputInterface $output): int
    {
        $result = Command::SUCCESS;
        foreach ([
            [
                'command' => 'runalyze:cleanup:backups',
            ],
            [
                'command' => 'runalyze:cleanup:posters',
            ],
            [
                'command' => 'runalyze:cleanup:imports',
                'days' => 7,
            ],
            [
                'command' => 'runalyze:cleanup:registrations',
            ],
            [
                'command' => 'runalyze:notifications:clear',
            ],
            [
                'command' => 'cache:pool:prune',
            ],
        ] as $arguments) {
            if ($output->isQuiet()) {
                $arguments['--quiet'] = true;
            }
            if ($this->runner->run(new ArrayInput($arguments), $output) !== Command::SUCCESS) {
                $result = Command::FAILURE;
            }
        }

        return $result;
    }
}
