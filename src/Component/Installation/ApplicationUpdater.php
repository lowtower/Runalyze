<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Console\ConsoleCommandRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;

final readonly class ApplicationUpdater
{
    public function __construct(
        private ConsoleCommandRunner $commandRunner,
        private LockFactory $lockFactory,
    ) {}

    public function status(OutputInterface $output, string $entityManager = 'default'): int
    {
        return $this->commandRunner->run(new ArrayInput([
            'command' => 'doctrine:migrations:status',
            '--em' => $entityManager,
        ]), $output);
    }

    /**
     * Historical migrations can write data even during a Doctrine dry run.
     */
    public function preview(OutputInterface $output): int
    {
        $result = $this->status($output);
        if ($result !== Command::SUCCESS) {
            return $result;
        }

        return $this->commandRunner->run(new ArrayInput([
            'command' => 'doctrine:migrations:list',
        ]), $output);
    }

    /**
     * @return ?int null if another application update holds the lock
     */
    public function update(OutputInterface $output, bool $clearProductionCache = false): ?int
    {
        $lock = $this->lockFactory->createLock('runalyze-database-update');
        if (! $lock->acquire()) {
            return null;
        }

        try {
            $result = $this->commandRunner->run(new ArrayInput([
                'command' => 'doctrine:migrations:migrate',
            ]), $output);
            if ($result !== Command::SUCCESS) {
                return $result;
            }

            $result = $this->commandRunner->run(new ArrayInput([
                'command' => 'messenger:setup-transports',
            ]), $output);
            if ($result !== Command::SUCCESS) {
                return $result;
            }

            if ($clearProductionCache) {
                return $this->commandRunner->run(new ArrayInput([
                    'command' => 'cache:clear',
                    '--env' => 'prod',
                    '--no-warmup' => true,
                ]), $output);
            }

            return Command::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
