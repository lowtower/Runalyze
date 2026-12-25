<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use Doctrine\DBAL\Connection;
use Generator;
use PDO;
use Pdo\Mysql;
use Runalyze\Util\File\GZipWriter;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

abstract class AbstractBackup
{
    public const array TABLES = [
        'account',
        'conf',
        'dataset',
        'plugin',
        'plugin_conf',
        'sport',
        'type',
        'user',
        'route',
        'training',
        'trackdata',
        'swimdata',
        'hrv',
        'equipment_type',
        'equipment_sport',
        'equipment',
        'equipment_to_sport',
        'activity_equipment',
        'tag',
        'activity_tag',
        'raceresult',
    ];

    protected GZipWriter $Writer;

    protected string $Filename;

    private readonly string $temporaryFilename;

    /**
     * @throws Throwable
     */
    public function __construct(
        string $filename,
        protected int $AccountID,
        protected Connection $connection,
        protected string $Prefix,
        protected string $RunalyzeVersion
    ) {
        $filesystem = new Filesystem();
        $this->temporaryFilename = $filesystem->tempnam(dirname($filename), '.backup-', '.tmp');

        try {
            $this->Writer = new GZipWriter($this->temporaryFilename);
        } catch (Throwable $throwable) {
            $filesystem->remove($this->temporaryFilename);
            throw $throwable;
        }

        $this->Filename = $filename;
    }

    final public function run(): void
    {
        $filesystem = new Filesystem();

        try {
            $this->startBackup();

            // Referenced rows must precede their dependants during import.
            foreach (self::TABLES as $table) {
                $tableName = $this->Prefix . $table;
                $this->startTableRows($tableName);
                $this->saveTableRows($tableName);
                $this->finishTableRows();
            }

            $this->finishBackup();

            $this->Writer->finish();
            $filesystem->rename($this->temporaryFilename, $this->Filename);
        } finally {
            $this->Writer->finish();
            $filesystem->remove($this->temporaryFilename);
        }
    }

    protected function startBackup(): void {}

    protected function finishBackup(): void {}

    /**
     * Rows are streamed, because the tables of a large account do not fit into memory.
     *
     * @return Generator<int, array<array-key, mixed>>
     */
    final protected function rows(string $tableName, bool $numeric = false): Generator
    {
        $query = 'SELECT * FROM `' . $tableName . '`' . $this->accountCondition($tableName);
        $this->bufferResults(false);

        try {
            $result = $this->connection->executeQuery($query, [$this->AccountID]);

            try {
                yield from $numeric ? $result->iterateNumeric() : $result->iterateAssociative();
            } finally {
                $result->free();
            }
        } finally {
            $this->bufferResults(true);
        }
    }

    private function bufferResults(bool $buffered): void
    {
        $connection = $this->connection->getNativeConnection();

        if ($connection instanceof PDO) {
            $connection->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, $buffered);
        }
    }

    private function accountCondition(string $tableName): string
    {
        return match ($tableName) {
            $this->Prefix . 'account' => ' WHERE `id`=? LIMIT 1',
            $this->Prefix . 'plugin_conf' => $this->relatedAccountCondition('pluginid', 'plugin'),
            $this->Prefix . 'equipment_sport' => $this->relatedAccountCondition('equipment_typeid', 'equipment_type'),
            $this->Prefix . 'equipment_to_sport' => $this->relatedAccountCondition('equipment_id', 'equipment'),
            $this->Prefix . 'activity_equipment' => $this->relatedAccountCondition('equipmentid', 'equipment'),
            $this->Prefix . 'activity_tag' => $this->relatedAccountCondition('tagid', 'tag'),
            default => ' WHERE `accountid`=?',
        };
    }

    private function relatedAccountCondition(string $column, string $table): string
    {
        return ' WHERE `' . $column . '` IN (SELECT `id` FROM `' . $this->Prefix . $table . '` WHERE `accountid`=?)';
    }

    protected function startTableRows(string $tableName): void {}

    protected function finishTableRows(): void {}

    abstract protected function saveTableRows(string $tableName): void;
}
