<?php

declare(strict_types=1);

namespace App\Component\Installation;

/**
 * Reads the MariaDB dumps shipped with RUNALYZE, including trigger bodies delimited by //.
 */
final class SchemaSqlReader
{
    private const array KEYWORDS = ['USE', 'SET', 'LOCK', 'SHOW', 'DROP', 'GRANT', 'ALTER', 'UNLOCK', 'CREATE', 'INSERT', 'UPDATE', 'DELETE', 'REVOKE', 'REPLACE', 'RENAME', 'TRUNCATE'];

    /**
     * @return non-empty-list<string>
     * @throws InstallationFailed if the dump is missing or incomplete
     */
    public function read(string $filename, string $databasePrefix): array
    {
        $statements = [];
        $query = '';
        $inTrigger = false;
        foreach (@file($filename) ?: [] as $line) {
            $line = str_replace('runalyze_', $databasePrefix, trim($line));
            if ($inTrigger) {
                if (str_starts_with($line, 'DELIMITER')) {
                    $inTrigger = false;
                    $statements[] = trim($query);
                    $query = '';
                } elseif ($line !== '//') {
                    $query .= ' ' . $line;
                }

                continue;
            }

            $keyword = strtoupper(explode(' ', $line, 2)[0]);
            if ($keyword === 'DELIMITER') {
                $inTrigger = true;
                $query = '';

                continue;
            }

            if ($query === '' && in_array($keyword, self::KEYWORDS, true)) {
                $query = $line;
            } elseif ($query !== '') {
                $query .= ' ' . $line;
            }

            if (str_ends_with($query, ';')) {
                $statements[] = $query;
                $query = '';
            }
        }

        if ($inTrigger || $query !== '') {
            throw new InstallationFailed('The database structure file contains an incomplete statement.');
        }

        if ($statements === []) {
            throw new InstallationFailed('The database structure file contains no executable statements.');
        }

        return $statements;
    }
}
