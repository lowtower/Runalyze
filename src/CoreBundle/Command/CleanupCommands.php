<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Command;

use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactoryInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final readonly class CleanupCommands
{
    public function __construct(
        private Filesystem $filesystem,
        private FinderFactoryInterface $finderFactory,
        #[Autowire(param: 'app.data_directory')]
        private string $dataDirectory,
        #[Autowire(param: 'app.backup_storage_period')]
        private int $backupStoragePeriod,
        #[Autowire(param: 'app.poster_storage_period')]
        private int $posterStoragePeriod,
    ) {}

    #[AsCommand(name: 'runalyze:cleanup:backups', description: 'Cleanup user backups older than parameter: backup_storage_period')]
    public function backups(
        OutputInterface $output,
        #[Argument(description: 'min. age backups')]
        ?string $days = null,
    ): int {
        return $this->cleanup(
            $output,
            'backups',
            $this->dataDirectory . '/backup-tool/backup',
            '*.gz',
            $days ?: (string) $this->backupStoragePeriod,
        );
    }

    #[AsCommand(name: 'runalyze:cleanup:posters', description: 'Cleanup posters older than parameter: poster_storage_period')]
    public function posters(
        OutputInterface $output,
        #[Argument(description: 'min. age posters')]
        ?string $days = null,
    ): int {
        return $this->cleanup(
            $output,
            'posters',
            $this->dataDirectory . '/poster/',
            '*.png',
            $days ?: (string) $this->posterStoragePeriod,
        );
    }

    private function cleanup(OutputInterface $output, string $kind, string $directory, string $pattern, string $days): int
    {
        $output->writeln(sprintf('<info>Delete all %s older than %s days</info>', $kind, $days));

        $finder = $this->finderFactory->create();
        $finder
            ->files()
            ->name($pattern)
            ->in($directory)
            ->date(sprintf('until %s days ago', $days));

        $deleted = $finder->count();

        foreach ($finder as $file) {
            $this->filesystem->remove($file->getPathname());
        }

        $output->writeln(sprintf('<info>%s deleted %s</info>', $deleted, $kind));
        $output->writeln('');

        return Command::SUCCESS;
    }
}
