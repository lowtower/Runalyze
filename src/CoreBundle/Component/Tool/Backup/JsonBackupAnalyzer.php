<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use InvalidArgumentException;
use JsonException;
use Runalyze\Util\File\GZipReader;

class JsonBackupAnalyzer
{
    protected string $VersionString = '';

    /**
     * @var array<string, int> Table name to row count.
     */
    protected array $NumberOf = [];

    /**
     * @var list<string>
     */
    private array $formatErrors = [];

    /**
     * @param string $fileName absolute path
     * @param string $RunalyzeVersion runalyze version string
     */
    public function __construct(
        string $fileName,
        protected string $RunalyzeVersion
    ) {
        $reader = new GZipReader($fileName);

        $tableName = null;
        $lineNumber = 0;

        try {
            while (! $reader->eof()) {
                $rawLine = $reader->readLine();
                if ($rawLine === false) {
                    if (! $reader->eof()) {
                        $this->formatErrors[] = 'Could not read backup data.';
                    }

                    break;
                }

                ++$lineNumber;
                $line = rtrim($rawLine, "\r\n");

                if (trim($line) === '') {
                    $tableName = null;
                } elseif (preg_match('/^\{"TABLE":"([^"]+)"\}$/D', $line, $matches)) {
                    if ($tableName !== null) {
                        $this->formatErrors[] = 'Missing table separator at line ' . $lineNumber;
                    }

                    $tableName = $matches[1];
                    if (isset($this->NumberOf[$tableName])) {
                        $this->formatErrors[] = 'Duplicate table: ' . $tableName;
                    }

                    $this->NumberOf[$tableName] ??= 0;
                } elseif (str_starts_with($line, 'version=') && $tableName === null) {
                    if ($this->VersionString !== '') {
                        $this->formatErrors[] = 'Duplicate backup version at line ' . $lineNumber;
                    }

                    $this->VersionString = substr($line, 8);
                } else {
                    if ($tableName === null || ! str_starts_with($line, '{')) {
                        $this->formatErrors[] = 'Unexpected backup data at line ' . $lineNumber;

                        continue;
                    }

                    try {
                        JsonBackupRow::decode($line);
                        ++$this->NumberOf[$tableName];
                    } catch (JsonException|InvalidArgumentException) {
                        $this->formatErrors[] = 'Invalid backup data row at line ' . $lineNumber;
                    }
                }
            }
        } finally {
            $reader->close();
        }
    }

    public function count(string $tableName): int
    {
        return $this->NumberOf[$tableName] ?? 0;
    }

    public function fileIsOkay(): bool
    {
        return $this->versionIsOkay() && $this->expectedTablesAreThere() && $this->formatErrors === [];
    }

    public function versionIsOkay(): bool
    {
        return self::extractMajorAndMinorVersion($this->RunalyzeVersion) === self::extractMajorAndMinorVersion($this->VersionString);
    }

    public function fileVersion(): string
    {
        if ($this->VersionString === '') {
            return 'unknown';
        }

        return 'v' . $this->VersionString;
    }

    protected function expectedTablesAreThere(): bool
    {
        $Expected = $this->expectedTables();
        $Found = array_keys($this->NumberOf);

        sort($Expected);
        sort($Found);

        return $Expected === $Found;
    }

    /**
     * @return list<string> Error messages.
     */
    public function errors(): array
    {
        $Expected = $this->expectedTables();
        $Found = array_keys($this->NumberOf);
        $Errors = $this->formatErrors;

        foreach (array_diff($Expected, $Found) as $MissingKey) {
            $Errors[] = 'Missing table: ' . $MissingKey;
        }

        foreach (array_diff($Found, $Expected) as $AdditionalKey) {
            $Errors[] = 'Additional table: ' . $AdditionalKey;
        }

        return $Errors;
    }

    /**
     * @return array<int, string> table names with default prefix 'runalyze_'
     */
    protected function expectedTables(): array
    {
        return [
            'runalyze_account',
            'runalyze_conf',
            'runalyze_dataset',
            'runalyze_hrv',
            'runalyze_plugin',
            'runalyze_plugin_conf',
            'runalyze_route',
            'runalyze_sport',
            'runalyze_swimdata',
            'runalyze_training',
            'runalyze_trackdata',
            'runalyze_type',
            'runalyze_user',
            'runalyze_equipment_type',
            'runalyze_equipment_sport',
            'runalyze_equipment_to_sport',
            'runalyze_equipment',
            'runalyze_activity_equipment',
            'runalyze_activity_tag',
            'runalyze_tag',
            'runalyze_raceresult',
        ];
    }

    /**
     * Extract major and minor version, i.e. 'X.Y' of any 'X.Y[.Z][-abc]'
     */
    public static function extractMajorAndMinorVersion(string $versionString): string
    {
        if (preg_match('/^(\d+\.\d+)/', $versionString, $matches)) {
            return $matches[1];
        }

        return '';
    }
}
