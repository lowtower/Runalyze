<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement;
use InvalidArgumentException;

class BulkInserter
{
    private readonly Statement $statement;

    private readonly bool $includeAccount;

    private readonly bool $generatesId;

    private readonly int $columnCount;

    /**
     * @param list<string> $columns
     * @throws Exception
     */
    public function __construct(
        private readonly Connection $connection,
        string $tableName,
        array $columns,
        private readonly int $accountID,
        string $databasePrefix
    ) {
        $this->columnCount = count($columns);
        $this->includeAccount = ! in_array($tableName, [
            'runalyze_equipment_sport',
            'runalyze_equipment_to_sport',
            'runalyze_activity_equipment',
            'runalyze_activity_tag',
        ], true);
        $this->generatesId = $this->includeAccount && ! in_array($tableName, [
            'runalyze_trackdata',
            'runalyze_swimdata',
            'runalyze_hrv',
            'runalyze_raceresult',
        ], true);

        if ($this->includeAccount) {
            $columns[] = 'accountid';
        }

        $tableName = str_replace('runalyze_', $databasePrefix, $tableName);
        $preparedColumns = implode(',', array_map($connection->quoteSingleIdentifier(...), $columns));
        $preparedValues = implode(',', array_fill(0, count($columns), '?'));

        $this->statement = $connection->prepare('INSERT INTO ' . $connection->quoteSingleIdentifier($tableName) . ' (' . $preparedColumns . ') VALUES (' . $preparedValues . ')');
    }

    /**
     * @param list<mixed> $values
     * @return int generated ID, or zero for tables without an identity column
     * @throws Exception
     * @throws InvalidArgumentException
     */
    public function insert(array $values): int
    {
        if (count($values) !== $this->columnCount) {
            throw new InvalidArgumentException('Backup row does not match the prepared columns.');
        }

        if ($this->includeAccount) {
            $values[] = $this->accountID;
        }

        foreach ($values as $index => $value) {
            $this->statement->bindValue($index + 1, $value, match (true) {
                $value === null => ParameterType::NULL,
                is_int($value) => ParameterType::INTEGER,
                is_bool($value) => ParameterType::BOOLEAN,
                default => ParameterType::STRING,
            });
        }

        $this->statement->executeStatement();

        return $this->generatesId ? (int) $this->connection->lastInsertId() : 0;
    }
}
