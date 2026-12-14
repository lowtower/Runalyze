<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Runalyze\Util\File\GZipWriter;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

abstract class AbstractBackup
{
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

            // REMINDER: think about required order, e.g.
            // - plugin before plugin_conf
            // - sport/type/route before training
            // - training before trackdata/swimdata/hrv
            // - equipment_Type before equipment_sport before equipment before activity_equipment
            // - tag before activity_tag
            $Tables = [
                $this->Prefix . 'account',
                $this->Prefix . 'conf',
                $this->Prefix . 'dataset',
                $this->Prefix . 'plugin',
                $this->Prefix . 'plugin_conf',
                $this->Prefix . 'sport',
                $this->Prefix . 'type',
                $this->Prefix . 'user',
                $this->Prefix . 'route',
                $this->Prefix . 'training',
                $this->Prefix . 'trackdata',
                $this->Prefix . 'swimdata',
                $this->Prefix . 'hrv',
                $this->Prefix . 'equipment_type',
                $this->Prefix . 'equipment_sport',
                $this->Prefix . 'equipment',
                $this->Prefix . 'equipment_to_sport',
                $this->Prefix . 'activity_equipment',
                $this->Prefix . 'tag',
                $this->Prefix . 'activity_tag',
                $this->Prefix . 'raceresult',
            ];

            foreach ($Tables as $TableName) {
                $this->saveTableRows($TableName);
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

    private function saveTableRows(string $tableName): void
    {
        $columnInfo = $this->connection->fetchAllAssociative('SHOW COLUMNS FROM ' . $tableName);
        $query = 'SELECT * FROM `' . $tableName . '`' . $this->accountCondition($tableName);

        $this->startTableRows($tableName);

        $result = $this->connection->executeQuery($query, [$this->AccountID]);
        try {
            $this->saveRowsFromStatement($tableName, $columnInfo, $result);
        } finally {
            $result->free();
        }

        $this->finishTableRows();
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

    /**
     * @param list<array<array-key, mixed>> $columnInfo
     */
    abstract protected function saveRowsFromStatement(string $tableName, array $columnInfo, Result $statement): void;
}
