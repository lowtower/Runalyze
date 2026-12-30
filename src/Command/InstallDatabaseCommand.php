<?php

namespace App\Command;

use App\Component\Account\FirstAdministrator;
use App\Component\Installation\InstallationRequirements;
use Doctrine\DBAL\Connection;
use LogicException;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

#[\Symfony\Component\Console\Attribute\AsCommand(name: 'runalyze:install:database', description: 'Setup RUNALYZE database.')]
class InstallDatabaseCommand extends Command
{
    public const string DATABASE_STRUCTURE_FILE = 'migrations/structure.sql';

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly FirstAdministrator $firstAdministrator,
        private readonly InstallationRequirements $requirements,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('prepare-admin', null, InputOption::VALUE_NONE, 'Prepare first administrator setup on an empty database.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('prepare-admin') !== true) {
            return $this->initializeDatabase($output, false);
        }

        $lock = $this->lockFactory->createLock('runalyze-initialize-database');
        if (! $lock->acquire()) {
            $output->writeln('<error>Another installation is preparing the database.</error>');

            return Command::FAILURE;
        }

        try {
            if (! $this->requirements->hasUnusedPrefix()) {
                $output->writeln('<error>Installation requires an entirely empty database.</error>');

                return Command::FAILURE;
            }

            return $this->initializeDatabase($output, true);
        } finally {
            $lock->release();
        }
    }

    private function initializeDatabase(OutputInterface $output, bool $prepareAdmin): int
    {
        $output->writeln('<info>Setup RUNALYZE database...</info>');
        $output->writeln('');
        $output->writeln(sprintf('  <info>Importing %s ...</info>', self::DATABASE_STRUCTURE_FILE));
        $output->writeln('');

        $this->importDatabaseStructure();

        $output->writeln('  <info>Database has been successfully initialized.</info>');

        $output->writeln('');

        $exitCode = $this->addAllMigrationsToDatabase();
        if ($exitCode !== Command::SUCCESS) {
            $output->writeln('<error>Could not record the migration history.</error>');

            return $exitCode;
        }

        if ($prepareAdmin) {
            $this->firstAdministrator->prepare();
        }

        $output->writeln('  <info>Migrations have been successfully applied to database.</info>');

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }

    /**
     * @throws RuntimeException if the structure file contains no executable statements
     */
    protected function importDatabaseStructure(): void
    {
        $fileName = $this->projectDirectory . '/' . self::DATABASE_STRUCTURE_FILE;
        $queries = $this->getSqlFileAsArray($fileName, $this->databasePrefix);

        if ($queries === []) {
            throw new RuntimeException(sprintf('Database structure file "%s" contains no executable statements.', $fileName));
        }

        foreach ($queries as $query) {
            $this->connection->executeStatement($query);
        }
    }

    /**
     * @throws LogicException if the command does not belong to an application
     */
    private function addAllMigrationsToDatabase(): int
    {
        $app = $this->getApplication() ?? throw new LogicException('The command requires a console application.');
        $app->setAutoExit(false);

        $input = new StringInput('doctrine:migrations:version --add --all -n -q');
        $output = new NullOutput();

        $previousShellVerbosity = getenv('SHELL_VERBOSITY');

        try {
            return $app->run($input, $output);
        } finally {
            putenv($previousShellVerbosity === false ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY=' . $previousShellVerbosity);
        }
    }

    /**
     * Import a sql-file
     *
     * @return string[]
     */
    public function getSqlFileAsArray(string $filename, string $databasePrefix, bool $removeDelimiter = true): array
    {
        $MRK = ['DELIMITER', 'USE', 'SET', 'LOCK', 'SHOW', 'DROP', 'GRANT', 'ALTER', 'UNLOCK', 'CREATE', 'INSERT', 'UPDATE', 'DELETE', 'REVOKE', 'REPLACE', 'RENAME', 'TRUNCATE'];
        $SQL = @file($filename);
        $query = '';
        $array = [];
        $inDelimiter = false;

        if (! is_array($SQL)) {
            $SQL = [];
        }

        foreach ($SQL as $line) {
            $line = trim($line);
            $line = str_replace('runalyze_', $databasePrefix, $line);

            if ($inDelimiter) {
                if (mb_substr($line, 0, 9) === 'DELIMITER') {
                    $inDelimiter = false;
                    $query .= $removeDelimiter ? '' : ' ' . $line;
                    $array[] = $query;
                } elseif (trim($line) !== '//') {
                    $query .= ' ' . $line;
                }
            } else {
                $AA = explode(' ', $line);
                if (in_array(strtoupper($AA[0]), $MRK, true)) {
                    if ($AA[0] == 'DELIMITER') {
                        $inDelimiter = true;
                        $query = $removeDelimiter ? '' : $line;
                    } else {
                        $query = $line;
                    }
                } elseif (strlen($query) > 1) {
                    $query .= ' ' . $line;
                }

                if (str_ends_with($query, ';')) {
                    $array[] = $query;
                    $query = '';
                }
            }
        }

        return $array;
    }
}
