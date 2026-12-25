<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

class SqlBackup extends AbstractBackup
{
    protected function startBackup(): void
    {
        $this->Writer->addToFile('-- RUNALYZE BACKUP' . "\n");
        $this->Writer->addToFile('-- ' . "\n");
        $this->Writer->addToFile('-- Date: ' . date('c') . "\n");
        $this->Writer->addToFile('-- Version: ' . $this->RunalyzeVersion . "\n\n");
    }

    protected function saveTableRows(string $tableName): void
    {
        foreach ($this->rows($tableName, numeric: true) as $row) {
            $values = implode(',', array_map(
                static fn (mixed $value): string => $value === null ? 'NULL' : '"' . addslashes((string) $value) . '"',
                $row
            ));

            $this->Writer->addToFile('INSERT INTO ' . $tableName . ' VALUES(' . str_replace("\n", '\\n', $values) . ');' . "\n");
        }
    }
}
