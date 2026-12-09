<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use PDO;
use PDOStatement;

class JsonBackup extends AbstractBackup
{
    protected bool $TablesStarted = false;

    protected function startBackup(): void
    {
        $this->Writer->addToFile('version=' . $this->RunalyzeVersion . "\n\n");
    }

    protected function startTableRows(string $tableName): void
    {
        $tableName = str_replace($this->Prefix, 'runalyze_', $tableName);
        $this->Writer->addToFile('{"TABLE":"' . $tableName . '"}' . "\n");
    }

    protected function finishTableRows(): void
    {
        $this->Writer->addToFile("\n");
    }

    /**
     * @param list<array<array-key, mixed>> $columnInfo
     */
    protected function saveRowsFromStatement(string $tableName, array $columnInfo, PDOStatement $statement): void
    {
        if ($tableName === $this->Prefix . 'account') {
            return;
        }

        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['id'] ?? '';
            unset($row['id']);

            if (isset($row['accountid'])) {
                unset($row['accountid']);
            }

            $this->Writer->addToFile('{"' . $id . '":' . json_encode($row) . '}' . "\n");
        }
    }
}
