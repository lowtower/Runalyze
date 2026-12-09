<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use PDO;
use PDOforRunalyze;
use PDOStatement;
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
        protected PDO $PDO,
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
        if ($this->PDO instanceof PDOforRunalyze) {
            $this->PDO->stopAddingAccountID();
        }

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
            if ($this->PDO instanceof PDOforRunalyze) {
                $this->PDO->startAddingAccountID();
            }

            $this->Writer->finish();
            $filesystem->remove($this->temporaryFilename);
        }
    }

    protected function startBackup(): void {}

    protected function finishBackup(): void {}

    private function saveTableRows(string $tableName): void
    {
        $columnInfo = $this->PDO->query('SHOW COLUMNS FROM ' . $tableName)->fetchAll(PDO::FETCH_ASSOC);

        $query = 'SELECT * FROM `' . $tableName . '`';
        $ids = $this->addConditionToQuery($query, $tableName);

        $this->startTableRows($tableName);

        if (! is_array($ids) || $ids !== []) {
            $statement = $this->PDO->query($query);
            $this->saveRowsFromStatement($tableName, $columnInfo, $statement);
        }

        $this->finishTableRows();
    }

    /**
     * @return list<int|numeric-string>|false
     */
    private function addConditionToQuery(string &$query, string $tableName): array|false
    {
        $ids = false;

        if ($tableName === $this->Prefix . 'account') {
            $query .= ' WHERE `id`=' . $this->AccountID . ' LIMIT 1';
        } elseif ($tableName === $this->Prefix . 'plugin_conf') {
            $ids = $this->fetchPluginIDs();
            $query .= ' WHERE `pluginid` IN(' . implode(',', $ids) . ')';
        } elseif ($tableName === $this->Prefix . 'equipment_sport') {
            $ids = $this->fetchEquipmentTypeIDs();
            $query .= ' WHERE `equipment_typeid` IN(' . implode(',', $ids) . ')';
        } elseif ($tableName === $this->Prefix . 'equipment_to_sport') {
            $ids = $this->fetchEquipmentIDs();
            $query .= ' WHERE `equipment_id` IN(' . implode(',', $ids) . ')';
        } elseif ($tableName === $this->Prefix . 'activity_equipment') {
            $ids = $this->fetchEquipmentIDs();
            $query .= ' WHERE `equipmentid` IN(' . implode(',', $ids) . ')';
        } elseif ($tableName === $this->Prefix . 'activity_tag') {
            $ids = $this->fetchTagIDs();
            $query .= ' WHERE `tagid` IN(' . implode(',', $ids) . ')';
        } else {
            $query .= ' WHERE `accountid`=' . $this->AccountID;
        }

        return $ids;
    }

    protected function startTableRows(string $tableName): void {}

    protected function finishTableRows(): void {}

    /**
     * @return list<int|numeric-string>
     */
    private function fetchPluginIDs(): array
    {
        return $this->PDO->query('SELECT `id` FROM `' . $this->Prefix . 'plugin` WHERE `accountid`=' . $this->AccountID)->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<int|numeric-string>
     */
    private function fetchEquipmentIDs(): array
    {
        return $this->PDO->query('SELECT `id` FROM `' . $this->Prefix . 'equipment` WHERE `accountid`=' . $this->AccountID)->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<int|numeric-string>
     */
    private function fetchTagIDs(): array
    {
        return $this->PDO->query('SELECT `id` FROM `' . $this->Prefix . 'tag` WHERE `accountid`=' . $this->AccountID)->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<int|numeric-string>
     */
    private function fetchEquipmentTypeIDs(): array
    {
        return $this->PDO->query('SELECT `id` FROM `' . $this->Prefix . 'equipment_type` WHERE `accountid`=' . $this->AccountID)->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @param list<array<array-key, mixed>> $columnInfo
     */
    abstract protected function saveRowsFromStatement(string $tableName, array $columnInfo, PDOStatement $statement): void;
}
