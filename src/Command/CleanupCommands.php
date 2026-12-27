<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Tool\Backup\FinderFactoryInterface;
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
        ?int $days = null,
    ): int {
        return $this->cleanup(
            $output,
            'backups',
            $this->dataDirectory . '/backup-tool/backup',
            ['*.gz', '*.zip'],
            $days ?: $this->backupStoragePeriod,
        );
    }

    #[AsCommand(name: 'runalyze:cleanup:posters', description: 'Cleanup posters older than parameter: poster_storage_period')]
    public function posters(
        OutputInterface $output,
        #[Argument(description: 'min. age posters')]
        ?int $days = null,
    ): int {
        return $this->cleanup(
            $output,
            'posters',
            $this->dataDirectory . '/poster/',
            '*.png',
            $days ?: $this->posterStoragePeriod,
        );
    }

    #[AsCommand(name: 'runalyze:cleanup:imports', description: 'Remove expired pending and failed uploads')]
    public function imports(
        OutputInterface $output,
        #[Argument(description: 'Minimum age in days, at least one')]
        int $days,
    ): int {
        if ($days < 1) {
            $output->writeln('<error>Retention must be at least one day.</error>');

            return Command::INVALID;
        }

        $deleted = 0;
        foreach ([
            'import/accounts' => '~^\d+/[^/]+$~D',
            'import/activity/failed' => '~^[a-f0-9]{32}/[^/]+$~D',
            'backup-tool/import' => '~^\d+-import-\d{8}-\d{4}-[a-f0-9]{8}\.json\.gz$~D',
        ] as $folder => $pattern) {
            $directory = $this->dataDirectory . '/' . $folder;
            if (! is_dir($directory) || is_link($directory)) {
                continue;
            }

            $files = $this->finderFactory->create()
                ->files()
                ->ignoreDotFiles(false)
                ->depth('<= 1')
                ->date(sprintf('before %d days ago', $days))
                ->in($directory);

            foreach ($files as $file) {
                if ($file->isLink() || ! preg_match($pattern, $file->getRelativePathname())) {
                    continue;
                }

                $this->filesystem->remove($file->getPathname());
                ++$deleted;
                if ($folder === 'import/activity/failed') {
                    // Only remove an empty directory, even if a writer has just added a file.
                    @rmdir($file->getPath());
                }
            }
        }

        $output->writeln(sprintf('<info>%d expired uploads deleted</info>', $deleted));

        return Command::SUCCESS;
    }

    /**
     * @param string|list<string> $pattern
     */
    private function cleanup(OutputInterface $output, string $kind, string $directory, string|array $pattern, int $days): int
    {
        $output->writeln(sprintf('<info>Delete all %s older than %d days</info>', $kind, $days));

        $finder = $this->finderFactory->create();
        $finder
            ->files()
            ->name($pattern)
            ->in($directory)
            ->date(sprintf('until %d days ago', $days));

        $deleted = $finder->count();

        foreach ($finder as $file) {
            $this->filesystem->remove($file->getPathname());
        }

        $output->writeln(sprintf('<info>%s deleted %s</info>', $deleted, $kind));
        $output->writeln('');

        return Command::SUCCESS;
    }
}
