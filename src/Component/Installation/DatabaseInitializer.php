<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Component\Account\FirstAdministrator;
use App\Console\ConsoleCommandRunner;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

final readonly class DatabaseInitializer
{
    public const string DATABASE_STRUCTURE_FILE = 'migrations/structure.sql';

    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private FirstAdministrator $firstAdministrator,
        private InstallationRequirements $requirements,
        private LockFactory $lockFactory,
        private ConsoleCommandRunner $commandRunner,
        private SchemaSqlReader $reader,
    ) {}

    /**
     * @throws InstallationFailed if setup is already in progress, the prefix is in use or the schema cannot be prepared
     */
    public function initialize(bool $prepareAdmin): void
    {
        $lock = $this->lockFactory->createLock('runalyze-initialize-database');
        if (! $lock->acquire()) {
            throw new InstallationFailed('Another installation is preparing the database.');
        }

        try {
            // Recheck under the lock even if the caller already checked the prefix.
            if (! $this->requirements->hasUnusedPrefix()) {
                throw new InstallationFailed('A table or view already uses this prefix. The existing schema has been left unchanged.');
            }

            $file = $this->projectDirectory . '/' . self::DATABASE_STRUCTURE_FILE;
            foreach ($this->reader->read($file, $this->databasePrefix) as $statement) {
                $this->connection->executeStatement($statement);
            }

            $result = $this->commandRunner->run(new ArrayInput([
                'command' => 'doctrine:migrations:version',
                '--add' => true,
                '--all' => true,
            ]), new NullOutput());
            if ($result !== Command::SUCCESS) {
                throw new InstallationFailed('Could not record the migration history.');
            }

            // MariaDB may commit DDL before the import finishes. Only a complete import can be resumed.
            if ($prepareAdmin) {
                $this->firstAdministrator->prepare();
            }
        } catch (DatabaseException $exception) {
            throw new InstallationFailed('Could not import the database. Check for a partial schema before retrying.', previous: $exception);
        } finally {
            $lock->release();
        }
    }
}
