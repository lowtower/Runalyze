<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use JsonException;

class JsonBackup extends AbstractBackup
{
    protected function startBackup(): void
    {
        $this->Writer->addToFile('version=' . $this->RunalyzeVersion . "\n\n");
    }

    protected function startTableRows(string $tableName): void
    {
        $tableName = 'runalyze_' . substr($tableName, strlen($this->Prefix));
        $this->Writer->addToFile('{"TABLE":"' . $tableName . '"}' . "\n");
    }

    protected function finishTableRows(): void
    {
        $this->Writer->addToFile("\n");
    }

    /**
     * @throws JsonException
     */
    protected function saveTableRows(string $tableName): void
    {
        if ($tableName === $this->Prefix . 'account') {
            return;
        }

        foreach ($this->rows($tableName) as $row) {
            $id = $row['id'] ?? '';
            unset($row['id'], $row['accountid']);

            $this->Writer->addToFile('{"' . $id . '":' . json_encode($row, JSON_THROW_ON_ERROR) . '}' . "\n");
        }
    }
}
