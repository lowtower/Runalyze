<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use PDO;
use PDOStatement;

class BulkInserter
{
    protected PDOStatement $Statement;

    /**
     * @param list<string> $columns
     */
    public function __construct(
        private readonly PDO $DB,
        string $tableName,
        array $columns,
        int $accountID,
        string $databasePrefix
    ) {
        $this->prepareStatement($tableName, $columns, $accountID, $databasePrefix);
    }

    /**
     * @param list<string> $columns
     */
    protected function prepareStatement(string $tableName, array $columns, int $accountID, string $databasePrefix): void
    {
        $tableName = str_replace('runalyze_', $databasePrefix, $tableName);
        $PreparedColumns = '`' . implode('`,`', $columns) . '`';
        $PreparedValues = implode(',', array_fill(0, count($columns), '?'));

        if (
            ! in_array($tableName, [$databasePrefix . 'equipment_sport', $databasePrefix . 'equipment_to_sport', $databasePrefix . 'activity_equipment', $databasePrefix . 'activity_tag'], true)
        ) {
            $PreparedColumns .= ',`accountid`';
            $PreparedValues .= ',' . $accountID;
        }

        $this->Statement = $this->DB->prepare('INSERT INTO `' . $tableName . '` (' . $PreparedColumns . ') VALUES (' . $PreparedValues . ')');
    }

    /**
     * @param list<mixed> $values
     * @return int last inserted ID
     */
    public function insert(array $values): int
    {
        $this->Statement->execute($values);

        return (int) $this->DB->lastInsertId();
    }
}
