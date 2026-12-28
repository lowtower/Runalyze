<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Activity\ActivityImportStatus;
use App\Entity\Account;
use App\Repository\AccountRepository;
use App\Services\Import\ActivityBulkImporter;
use FilesystemIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[AsCommand(name: 'runalyze:activity:bulk-import', description: 'Bulk import of activity files')]
class ActivityBulkImportCommand extends Command
{
    public function __construct(
        #[Autowire(param: 'app.data_directory')]
        private readonly string $dataDirectory,
        private readonly AccountRepository $accountRepository,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly Filesystem $filesystem,
        private readonly ActivityBulkImporter $importer
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'username')
            ->addArgument('path', InputArgument::REQUIRED, 'Path to files')
            ->addOption('sport', null, InputOption::VALUE_OPTIONAL, 'Override sport profile')
            ->addOption('move', null, InputOption::VALUE_OPTIONAL, 'Move imported files to specified folder');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $user = $this->accountRepository->loadUserByUsername($input->getArgument('username'));

        if (! $user instanceof Account) {
            $output->writeln('<fg=red>Unknown User</>');

            return Command::FAILURE;
        }

        $path = $input->getArgument('path');
        $sport = $input->getOption('sport');
        $moveFolder = $input->getOption('move');

        if (! empty($sport)) {
            $output->writeln('<info>using sport=' . $sport . '</info>');
        }

        if (! empty($moveFolder)) {
            $output->writeln('<info>move imported files to ' . $moveFolder . '</info>');
        }

        $stagingDirectory = $this->dataDirectory . '/import/bulk-' . bin2hex(random_bytes(16));
        $this->filesystem->mkdir($stagingDirectory, 0700);
        $previousToken = $this->tokenStorage->getToken();
        $previousTimezone = date_default_timezone_get();

        try {
            $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
            date_default_timezone_set($user->getDateTimeZone()->getName());
            $files = $this->stageFiles($path, $stagingDirectory);
            $report = $this->importer->import($user, $files, $sport, $output->writeln(...));
        } finally {
            date_default_timezone_set($previousTimezone);
            $this->tokenStorage->setToken($previousToken);
            $this->filesystem->remove($stagingDirectory);
        }

        if (! empty($moveFolder)) {
            foreach ($files as $file) {
                if ($report->statusFor($file) === ActivityImportStatus::Failed) {
                    continue;
                }

                $moveTo = $path . '/' . $moveFolder . '/' . basename($file);
                if (! is_dir(dirname($moveTo)) || ! rename($path . '/' . basename($file), $moveTo)) {
                    $output->writeln('<fg=red>Cant move to ' . $moveTo . '</>');
                }
            }
        }

        $output->writeln('');
        $output->writeln('Done.');

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function stageFiles(string $path, string $stagingDirectory): array
    {
        $files = [];

        foreach (new FilesystemIterator($path) as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile()) {
                continue;
            }

            $target = $stagingDirectory . '/' . $file->getFilename();
            $this->filesystem->copy($file->getPathname(), $target);
            $files[] = $target;
        }

        sort($files);

        return $files;
    }
}
