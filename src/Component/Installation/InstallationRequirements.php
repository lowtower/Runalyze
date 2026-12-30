<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Services\WritableDirectories;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class InstallationRequirements
{
    public const string REQUIRED_PHP_BRANCH = '8.5';

    public const string RECOMMENDED_PHP_VERSION = '8.5.14';

    public function __construct(
        private Connection $connection,
        private WritableDirectories $directories,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private string $phpVersion = PHP_VERSION,
    ) {}

    public function hasUnusedPrefix(): bool
    {
        $schema = $this->connection->createSchemaManager();
        foreach ($schema->introspectTableNames() as $name) {
            if (str_starts_with($name->getUnqualifiedName()->getValue(), $this->databasePrefix)) {
                return false;
            }
        }

        foreach ($schema->introspectViews() as $view) {
            if (str_starts_with($view->getObjectName()->getUnqualifiedName()->getValue(), $this->databasePrefix)) {
                return false;
            }
        }

        return true;
    }

    public function check(bool $checkPrefix = true): InstallationReport
    {
        return new InstallationReport(
            str_starts_with($this->phpVersion, self::REQUIRED_PHP_BRANCH . '.'),
            version_compare($this->phpVersion, self::RECOMMENDED_PHP_VERSION, '>='),
            $checkPrefix ? $this->hasUnusedPrefix() : null,
            $this->directories->findUnwritable(),
        );
    }
}
