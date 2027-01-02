<?php

namespace App\Component\Tool\Backup;

use App\Component\Configuration\RunalyzeConfigurationList;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement;
use InvalidArgumentException;
use LogicException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class JsonImporter
{
    private const array NAME_COLUMNS = [
        'runalyze_sport' => 'name',
        'runalyze_type' => 'name',
        'runalyze_plugin' => 'key',
        'runalyze_equipment' => 'name',
        'runalyze_equipment_type' => 'name',
        'runalyze_tag' => 'tag',
    ];

    private const array UPDATE_COLUMNS = [
        'runalyze_conf' => ['key', 'value'],
        'runalyze_dataset' => ['active', 'position', 'keyid'],
        'runalyze_plugin' => ['active', 'order', 'key'],
        'runalyze_plugin_conf' => ['pluginid', 'config', 'value'],
    ];

    protected GZipReader $Reader;

    /**
     * @var array<string, array<int|string, int>> Maps [table][oldID] = newID
     */
    protected array $ReplaceIDs = [];

    /**
     * @var array<string, array<int|string, int|string>> Existing name-to-ID maps and relation lists.
     */
    protected array $ExistingData = [];

    /**
     * @var array<int|string, int|numeric-string>
     */
    protected array $InternalSportIds = [];

    /**
     * @var array<int, array{defaultTypeId: int, mainEquipmentTypeId: int}>
     */
    private array $newSportReferences = [];

    /**
     * @var array<string, mixed> Sport settings from the backup, which may precede the sport table.
     */
    private array $importedSportSettings = [];

    protected JsonImporterResults $Results;

    protected bool $OverwriteConfig = false;

    protected bool $OverwriteDataset = false;

    protected bool $OverwritePlugins = false;

    /**
     * @param string $fileName absolute path
     */
    public function __construct(
        string $fileName,
        protected Connection $DB,
        protected int $AccountID,
        protected string $DatabasePrefix,
        private readonly TranslatorInterface $translator
    ) {
        $this->Reader = new GZipReader($fileName);
        $this->Results = new JsonImporterResults($translator);
    }

    /**
     * @return list<array{label: string, deleted: int, updated: int, inserted: int}>
     */
    public function results(): array
    {
        return $this->Results->rows();
    }

    public function enableOverwritingConfig(bool $flag = true): void
    {
        $this->OverwriteConfig = $flag;
    }

    public function enableOverwritingDataset(bool $flag = true): void
    {
        $this->OverwriteDataset = $flag;
    }

    public function enableOverwritingPlugins(bool $flag = true): void
    {
        $this->OverwritePlugins = $flag;
    }

    public function deleteOldActivities(): void
    {
        $this->truncateTable('training');
        $this->truncateTable('route');
    }

    public function deleteOldBodyValues(): void
    {
        $this->truncateTable('user');
    }

    /**
     * @throws Throwable
     */
    public function importData(bool $deleteActivities = false, bool $deleteBodyValues = false, bool $synchronizeConfiguration = false): void
    {
        $this->importedSportSettings = [];
        $previousResults = clone $this->Results;

        try {
            $this->DB->transactional(function () use ($deleteActivities, $deleteBodyValues, $synchronizeConfiguration): void {
                if ($synchronizeConfiguration) {
                    $this->synchronizeConfiguration();
                }

                if ($deleteActivities) {
                    $this->deleteOldActivities();
                }

                if ($deleteBodyValues) {
                    $this->deleteOldBodyValues();
                }

                $this->readExistingData();
                $this->readFile();
                $this->correctSportReferences();
                $this->correctConfigReferences();
            });
        } catch (Throwable $throwable) {
            $this->Results = $previousResults;

            throw $throwable;
        }
    }

    /**
     * @param string $table without prefix
     */
    private function truncateTable(string $table): void
    {
        $this->Results->addDeletes('runalyze_' . $table, (int) $this->DB->executeStatement('DELETE FROM `' . $this->DatabasePrefix . $table . '` WHERE `accountid`=?', [$this->AccountID]));
    }

    private function synchronizeConfiguration(): void
    {
        $configuration = new RunalyzeConfigurationList($this->translator);
        $defaults = $configuration->getDefaultVariablesByCategory();
        $table = '`' . $this->DatabasePrefix . 'conf`';
        $existing = [];

        foreach ($this->DB->fetchAllAssociative('SELECT `category`, `key` FROM ' . $table . ' WHERE `accountid` = ?', [$this->AccountID]) as $row) {
            $category = $row['category'];
            $key = $row['key'];

            if (! isset($defaults[$category])) {
                continue;
            }

            if (! array_key_exists($key, $defaults[$category])) {
                $this->DB->executeStatement('DELETE FROM ' . $table . ' WHERE `accountid` = ? AND `category` = ? AND `key` = ?', [$this->AccountID, $category, $key]);
            } else {
                $existing[$category][$key] = true;
            }
        }

        foreach ($defaults as $category => $values) {
            foreach ($values as $key => $value) {
                if (! isset($existing[$category][$key])) {
                    $this->DB->executeStatement('INSERT INTO ' . $table . ' (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', [$category, $key, $value, $this->AccountID]);
                }
            }
        }
    }

    private function readExistingData(): void
    {
        foreach (self::NAME_COLUMNS as $Table => $Column) {
            $this->ExistingData[$Table] = [];
            $prefixedTable = str_replace('runalyze_', $this->DatabasePrefix, $Table);
            if ($Table === 'runalyze_sport') {
                $statement = $this->DB->executeQuery('SELECT `id`, `internal_sport_id`, `' . $Column . '` FROM `' . $prefixedTable . '` WHERE `accountid`=?', [$this->AccountID]);
            } else {
                $statement = $this->DB->executeQuery('SELECT `id`,`' . $Column . '` FROM `' . $prefixedTable . '` WHERE `accountid`=?', [$this->AccountID]);
            }

            while ($row = $statement->fetchAssociative()) {
                $this->ExistingData[$Table][$row[$Column]] = (int) $row['id'];
                if ($Table === 'runalyze_sport' && ! empty($row['internal_sport_id'])) {
                    $this->InternalSportIds[$row['internal_sport_id']] = (int) $row['id'];
                }
            }
        }

        $this->ExistingData['runalyze_equipment_sport'] = $this->DB->fetchFirstColumn(
            'SELECT CONCAT(`sportid`, "-", `equipment_typeid`) FROM `' . $this->DatabasePrefix . 'equipment_sport` WHERE `equipment_typeid` IN (SELECT `id` FROM `' . $this->DatabasePrefix . 'equipment_type` WHERE `accountid`=?)',
            [$this->AccountID]
        );
        $this->ExistingData['runalyze_equipment_to_sport'] = $this->DB->fetchFirstColumn(
            'SELECT CONCAT(`sportid`, "-", `equipment_id`) FROM `' . $this->DatabasePrefix . 'equipment_to_sport` WHERE `equipment_id` IN (SELECT `id` FROM `' . $this->DatabasePrefix . 'equipment` WHERE `accountid`=?)',
            [$this->AccountID]
        );
    }

    private function readFile(): void
    {
        while (($line = $this->Reader->readLine()) !== false) {
            $line = trim($line);

            if (str_starts_with($line, '{"TABLE"')) {
                $tableName = substr($line, 10, -2);
                $this->readTable($tableName);
            }
        }
    }

    private function readTable(string $tableName): void
    {
        $tableSettings = [
            'import' => [
                'runalyze_sport',
                'runalyze_type',
                'runalyze_user',
                'runalyze_equipment_type',
                'runalyze_equipment_sport',
                'runalyze_equipment_to_sport',
                'runalyze_equipment',
                'runalyze_route',
                'runalyze_training',
                'runalyze_swimdata',
                'runalyze_trackdata',
                'runalyze_hrv',
                'runalyze_activity_equipment',
                'runalyze_tag',
                'runalyze_activity_tag',
                'runalyze_raceresult',
            ],
            'update' => [
                'runalyze_conf' => $this->OverwriteConfig,
                'runalyze_dataset' => $this->OverwriteDataset,
                'runalyze_plugin' => $this->OverwritePlugins,
                'runalyze_plugin_conf' => $this->OverwritePlugins,
            ],
        ];

        if (in_array($tableName, $tableSettings['import'], true)) {
            $this->importTable($tableName);
        } elseif (isset($tableSettings['update'][$tableName]) && $tableSettings['update'][$tableName]) {
            $this->updateTable($tableName);
        }
    }

    private function updateTable(string $tableName): void
    {
        $line = $this->Reader->readLine();

        if (! is_string($line) || $line === '' || $line[0] !== '{') {
            return;
        }

        $statement = $this->prepareUpdateStatement($tableName);

        while (is_string($line) && $line !== '' && $line[0] === '{') {
            [$id, $row] = JsonBackupRow::decode($line);

            $this->runPreparedStatement($tableName, $statement, (int) $id, $row);

            $line = $this->Reader->readLine();
        }
    }

    /**
     * @throws LogicException
     */
    private function prepareUpdateStatement(string $tableName): Statement
    {
        return match ($tableName) {
            'runalyze_conf' => $this->DB->prepare('UPDATE `' . $this->DatabasePrefix . 'conf` SET `value`=? WHERE `accountid`=? AND `key`=?'),
            'runalyze_dataset' => $this->DB->prepare('
                        UPDATE `' . $this->DatabasePrefix . 'dataset`
                        SET
                            `active`=?,
                            `position`=?
                        WHERE `accountid`=? AND `keyid`=?'),
            'runalyze_plugin' => $this->DB->prepare('UPDATE `' . $this->DatabasePrefix . 'plugin` SET `active`=?, `order`=? WHERE `accountid`=? AND `key`=?'),
            'runalyze_plugin_conf' => $this->DB->prepare('UPDATE `' . $this->DatabasePrefix . 'plugin_conf` SET `value`=? WHERE `pluginid`=? AND `config`=? AND `pluginid` IN (SELECT `id` FROM `' . $this->DatabasePrefix . 'plugin` WHERE `accountid`=?)'),
            default => throw new LogicException('Unhandled table name'),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @throws InvalidArgumentException if a column is missing
     */
    private function runPreparedStatement(string $tableName, Statement $statement, int $id, array $row): void
    {
        if (array_diff(self::UPDATE_COLUMNS[$tableName] ?? [], array_keys($row)) !== []) {
            throw new InvalidArgumentException('Backup row does not contain all required columns.');
        }

        switch ($tableName) {
            case 'runalyze_conf':
                if (in_array($row['key'], ['MAINSPORT', 'RUNNINGSPORT'], true)) {
                    $this->importedSportSettings[$row['key']] = $row['value'];
                }

                $values = [$row['value'], $this->AccountID, $row['key']];
                break;

            case 'runalyze_dataset':
                $values = [$row['active'], $row['position'], $this->AccountID, $row['keyid']];
                break;

            case 'runalyze_plugin':
                if (isset($this->ExistingData['runalyze_plugin'][(string) $row['key']])) {
                    $this->ExistingData['runalyze_plugin'][$id] = $this->ExistingData['runalyze_plugin'][(string) $row['key']];
                }

                $values = [$row['active'], $row['order'], $this->AccountID, $row['key']];
                break;

            case 'runalyze_plugin_conf':
                $pluginId = $this->ExistingData['runalyze_plugin'][$this->reference($row, 'pluginid')] ?? null;
                if ($pluginId === null) {
                    return;
                }

                $values = [$row['value'], $pluginId, $row['config'], $this->AccountID];
                break;

            default:
                return;
        }

        foreach ($values as $index => $value) {
            $statement->bindValue($index + 1, $value, $value === null ? ParameterType::NULL : ParameterType::STRING);
        }

        $this->Results->addUpdates($tableName, (int) $statement->executeStatement());
    }

    private function importTable(string $tableName): void
    {
        $line = $this->Reader->readLine();

        if (! is_string($line) || $line === '' || $line[0] !== '{') {
            return;
        }

        [, $row] = JsonBackupRow::decode($line);
        $columns = array_keys($row);
        $this->checkColumns($tableName, $columns);

        $bulkInserter = new BulkInserter($this->DB, $tableName, $columns, $this->AccountID, $this->DatabasePrefix);

        while (is_string($line) && $line !== '' && $line[0] === '{') {
            [$id, $row] = JsonBackupRow::decode($line);
            if (count($row) !== count($columns) || array_diff($columns, array_keys($row)) !== []) {
                throw new InvalidArgumentException('Backup row does not match the prepared columns.');
            }

            $row = array_replace(array_fill_keys($columns, null), $row);
            if (in_array(
                $tableName,
                [
                    'runalyze_equipment',
                    'runalyze_equipment_type',
                    'runalyze_plugin',
                    'runalyze_route',
                    'runalyze_type',
                    'runalyze_sport',
                    'runalyze_tag',
                ],
                true
            )) {
                if ($tableName === 'runalyze_sport' && isset($row['internal_sport_id'])) {
                    $internalId = (string) $row['internal_sport_id'];

                    if (isset($this->InternalSportIds[$internalId])) {
                        $this->ReplaceIDs[$tableName][$id] = (int) $this->InternalSportIds[$internalId];
                        $line = $this->Reader->readLine();

                        continue;
                    }
                }

                $name = isset(self::NAME_COLUMNS[$tableName]) ? (string) ($row[self::NAME_COLUMNS[$tableName]] ?? '') : '';

                if (isset($this->ExistingData[$tableName][$name])) {
                    $this->ReplaceIDs[$tableName][$id] = (int) $this->ExistingData[$tableName][$name];
                } else {
                    $originalRow = $row;
                    $this->correctValues($tableName, $row);

                    $this->ReplaceIDs[$tableName][$id] = $bulkInserter->insert(array_values($row));
                    if ($tableName === 'runalyze_sport') {
                        $defaultTypeId = (int) ($originalRow['default_typeid'] ?? 0);
                        $mainEquipmentTypeId = (int) ($originalRow['main_equipmenttypeid'] ?? 0);
                        if ($defaultTypeId !== 0 || $mainEquipmentTypeId !== 0) {
                            $this->newSportReferences[$this->ReplaceIDs[$tableName][$id]] = [
                                'defaultTypeId' => $defaultTypeId,
                                'mainEquipmentTypeId' => $mainEquipmentTypeId,
                            ];
                        }
                    }

                    $this->Results->addInserts($tableName, 1);
                }
            } elseif (
                $tableName === 'runalyze_equipment_sport'
                && $this->equipmentSportRelationDoesExist($this->reference($row, 'sportid'), $this->reference($row, 'equipment_typeid'))
            ) {
                // Hint: Don't insert this relation, it does exist already!
            } elseif (
                $tableName === 'runalyze_equipment_to_sport'
                && $this->equipmentToSportRelationDoesExist($this->reference($row, 'sportid'), $this->reference($row, 'equipment_id'))
            ) {
                // Hint: Don't insert this relation, it does exist already!
            } else {
                $this->correctValues($tableName, $row);

                if ($tableName === 'runalyze_training') {
                    $this->ReplaceIDs[$tableName][$id] = $bulkInserter->insert(array_values($row));
                } else {
                    $bulkInserter->insert(array_values($row));
                }

                $this->Results->addInserts($tableName, 1);
            }

            $line = $this->Reader->readLine();
        }
    }

    /**
     * Column names are case-insensitive in the database, but references are corrected by their exact name.
     * IDs and the account are assigned by the import. They are not part of a backup row.
     *
     * @param list<string> $columns
     * @throws InvalidArgumentException if a column does not exist with exactly this name or must not be set
     */
    private function checkColumns(string $tableName, array $columns): void
    {
        $table = str_replace('runalyze_', $this->DatabasePrefix, $tableName);
        $knownColumns = $this->DB->fetchFirstColumn('SHOW COLUMNS FROM ' . $this->DB->quoteSingleIdentifier($table));

        if (array_diff($columns, array_diff($knownColumns, ['id', 'accountid'])) !== []) {
            throw new InvalidArgumentException('Backup row contains unknown columns.');
        }
    }

    protected function equipmentSportRelationDoesExist(int $sportid, int $equipmentTypeid): bool
    {
        return isset($this->ReplaceIDs['runalyze_sport'][$sportid])
            && isset($this->ReplaceIDs['runalyze_equipment_type'][$equipmentTypeid])
            && in_array(
                $this->ReplaceIDs['runalyze_sport'][$sportid] . '-' . $this->ReplaceIDs['runalyze_equipment_type'][$equipmentTypeid],
                $this->ExistingData['runalyze_equipment_sport']
            );
    }

    protected function equipmentToSportRelationDoesExist(int $sportid, int $equipmentId): bool
    {
        return isset($this->ReplaceIDs['runalyze_sport'][$sportid])
            && isset($this->ReplaceIDs['runalyze_equipment'][$equipmentId])
            && in_array(
                $this->ReplaceIDs['runalyze_sport'][$sportid] . '-' . $this->ReplaceIDs['runalyze_equipment'][$equipmentId],
                $this->ExistingData['runalyze_equipment_to_sport']
            );
    }

    /**
     * @param array<string, mixed> $row
     * @throws InvalidArgumentException if the column is missing or does not contain an ID
     */
    private function reference(array $row, string $column): int
    {
        $id = $row[$column] ?? null;

        if ((! is_int($id) && ! is_string($id)) || ($id = filter_var($id, FILTER_VALIDATE_INT)) === false) {
            throw new InvalidArgumentException('Backup row contains an invalid reference.');
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function correctValues(string $tableName, array &$row): void
    {
        if ($tableName === 'runalyze_training') {
            $this->correctActivity($row);
        } elseif ($tableName === 'runalyze_sport') {
            if (isset($row['default_typeid'])) {
                $row['default_typeid'] = null;
            }

            if (isset($row['main_equipmenttypeid'])) {
                $row['main_equipmenttypeid'] = null;
            }
        } elseif ($tableName === 'runalyze_route' && array_key_exists('tiles', $row)) {
            // Backups from before Version20270102000000 contain tiles of another size. The database cleanup calculates them again.
            $row['tiles'] = null;
        } elseif ($tableName === 'runalyze_type') {
            $row['sportid'] = $this->correctID('runalyze_sport', $this->reference($row, 'sportid'));
        } elseif ($tableName === 'runalyze_trackdata') {
            $row['activityid'] = $this->correctID('runalyze_training', $this->reference($row, 'activityid'));
        } elseif ($tableName === 'runalyze_swimdata') {
            $row['activityid'] = $this->correctID('runalyze_training', $this->reference($row, 'activityid'));
        } elseif ($tableName === 'runalyze_hrv') {
            $row['activityid'] = $this->correctID('runalyze_training', $this->reference($row, 'activityid'));
        } elseif ($tableName === 'runalyze_equipment') {
            $row['typeid'] = $this->correctID('runalyze_equipment_type', $this->reference($row, 'typeid'));
        } elseif ($tableName === 'runalyze_equipment_sport') {
            $row['sportid'] = $this->correctID('runalyze_sport', $this->reference($row, 'sportid'));
            $row['equipment_typeid'] = $this->correctID('runalyze_equipment_type', $this->reference($row, 'equipment_typeid'));
        } elseif ($tableName === 'runalyze_equipment_to_sport') {
            $row['sportid'] = $this->correctID('runalyze_sport', $this->reference($row, 'sportid'));
            $row['equipment_id'] = $this->correctID('runalyze_equipment', $this->reference($row, 'equipment_id'));
        } elseif ($tableName === 'runalyze_activity_equipment') {
            $row['activityid'] = $this->correctID('runalyze_training', $this->reference($row, 'activityid'));
            $row['equipmentid'] = $this->correctID('runalyze_equipment', $this->reference($row, 'equipmentid'));
        } elseif ($tableName === 'runalyze_activity_tag') {
            $row['activityid'] = $this->correctID('runalyze_training', $this->reference($row, 'activityid'));
            $row['tagid'] = $this->correctID('runalyze_tag', $this->reference($row, 'tagid'));
        } elseif ($tableName === 'runalyze_raceresult') {
            $row['activity_id'] = $this->correctID('runalyze_training', $this->reference($row, 'activity_id'));
        }
    }

    /**
     * @param array<string, mixed> $activity
     */
    private function correctActivity(array &$activity): void
    {
        if (isset($activity['sportid'])) {
            $activity['sportid'] = $this->correctID('runalyze_sport', $this->reference($activity, 'sportid'));
        }

        if (isset($activity['typeid'])) {
            $activity['typeid'] = $this->correctID('runalyze_type', $this->reference($activity, 'typeid'));
        }

        if (isset($activity['routeid'])) {
            $activity['routeid'] = $this->correctID('runalyze_route', $this->reference($activity, 'routeid'));
        }
    }

    private function correctID(string $table, int $id): int
    {
        return $this->ReplaceIDs[$table][$id] ?? 0;
    }

    private function correctSportReferences(): void
    {
        foreach ($this->newSportReferences as $sportId => $references) {
            $defaultTypeId = $this->ReplaceIDs['runalyze_type'][$references['defaultTypeId']] ?? null;
            $mainEquipmentTypeId = $this->ReplaceIDs['runalyze_equipment_type'][$references['mainEquipmentTypeId']] ?? null;

            $this->DB->executeStatement(
                'UPDATE `' . $this->DatabasePrefix . 'sport`
                SET `default_typeid` = (SELECT `id` FROM `' . $this->DatabasePrefix . 'type` WHERE `id` = ? AND `accountid` = ? AND `sportid` = ?),
                    `main_equipmenttypeid` = (SELECT `id` FROM `' . $this->DatabasePrefix . 'equipment_type` WHERE `id` = ? AND `accountid` = ?)
                WHERE `id` = ? AND `accountid` = ?',
                [$defaultTypeId, $this->AccountID, $sportId, $mainEquipmentTypeId, $this->AccountID, $sportId, $this->AccountID]
            );
        }
    }

    private function correctConfigReferences(): void
    {
        foreach ($this->importedSportSettings as $key => $oldId) {
            if (! is_numeric($oldId)) {
                continue;
            }

            $sportId = $this->correctID('runalyze_sport', (int) $oldId);

            if ($sportId !== 0) {
                $this->DB->executeStatement(
                    'UPDATE `' . $this->DatabasePrefix . 'conf` SET `value`=? WHERE `accountid`=? AND `key`=?',
                    [$sportId, $this->AccountID, $key]
                );
            }
        }
    }
}
