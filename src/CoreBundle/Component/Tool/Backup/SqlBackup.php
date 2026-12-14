<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use Doctrine\DBAL\Result;

class SqlBackup extends AbstractBackup
{
    protected function startBackup(): void
    {
        $this->Writer->addToFile('-- RUNALYZE BACKUP' . "\n");
        $this->Writer->addToFile('-- ' . "\n");
        $this->Writer->addToFile('-- Date: ' . date('c') . "\n");
        $this->Writer->addToFile('-- Version: ' . $this->RunalyzeVersion . "\n\n");
    }

    /**
     * @param list<array<array-key, mixed>> $columnInfo
     */
    protected function saveRowsFromStatement(string $tableName, array $columnInfo, Result $statement): void
    {
        while ($row = $statement->fetchNumeric()) {
            $values = '';

            foreach ($row as $i => $value) {
                if ($i > 0) {
                    $values .= ',';
                }

                if (empty($value) && $columnInfo[$i]['Null'] == 'YES') {
                    $values .= 'NULL';
                } else {
                    $values .= '"' . addslashes($value) . '"';
                }
            }

            $this->Writer->addToFile('INSERT INTO ' . $tableName . ' VALUES(' . str_replace("\n", '\\n', $values) . ');' . "\n");
        }
    }
}
