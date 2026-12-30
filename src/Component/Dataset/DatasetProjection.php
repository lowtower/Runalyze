<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use App\Component\Activity\Data\ActivityDetails;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the dataset projection without accessing the database.
 */
class DatasetProjection
{
    /**
     * @var list<string>
     */
    protected array $AdditionalColumns = [];

    /**
     * @var array<string, array<string, string>>
     */
    protected array $JoinTables = [];

    public function __construct(
        protected DatasetConfiguration $Configuration,
        protected readonly TranslatorInterface $translator,
        private readonly string $tablePrefix
    ) {}

    public function resetJoins(): void
    {
        $this->JoinTables = [];
    }

    public function queryToSelectJoinedFields(): string
    {
        $query = '';

        foreach ($this->JoinTables as $joinData) {
            $query .= ', ' . $joinData['field'];
        }

        return $query;
    }

    public function queryToJoinTables(): string
    {
        $query = '';

        foreach ($this->JoinTables as $joinData) {
            $query .= $joinData['join'] . ' ';
        }

        return $query;
    }

    public function queryToGroupByActivity(): string
    {
        if ($this->JoinTables !== []) {
            return 'GROUP BY `t`.`id`';
        }

        return '';
    }

    public function queryToSelectAllKeys(): string
    {
        return $this->queryToSelectKeys(
            $this->collectColumnsForKeys($this->Configuration->allKeys())
        );
    }

    public function queryToSelectActiveKeys(): string
    {
        return $this->queryToSelectKeys(
            $this->collectColumnsForKeys($this->Configuration->activeKeys())
        );
    }

    /**
     * @param list<string> $arrayOfKeys
     */
    protected function queryToSelectKeys(array $arrayOfKeys): string
    {
        return $arrayOfKeys === [] ? '1' : '`t`.`' . implode('`, `t`.`', $arrayOfKeys) . '`';
    }

    /**
     * @param list<DatasetKey> $keys
     * @return list<string>
     */
    protected function collectColumnsForKeys(array $keys): array
    {
        $columns = $this->defaultColumns();

        foreach ($keys as $key) {
            $column = $key->column($this->translator);
            $joinDefinition = $column->joinDefinition($this->tablePrefix);
            if ($joinDefinition !== null) {
                $this->JoinTables[$joinDefinition['alias']] ??= $joinDefinition;
            }

            $columns = [...$columns, ...$column->fields()];

            if ($key->isWeatherColumn()) {
                // Source IDs are row metadata, not values to be aggregated.
                $columns[] = ActivityDetails::WEATHER_SOURCE;
            }

            if ($key === DatasetKey::Temperature) {
                $columns[] = ActivityDetails::TIME_IN_SECONDS;
            }
        }

        return array_values(array_unique($columns));
    }

    /**
     * @return list<string>
     */
    protected function defaultColumns(): array
    {
        return array_merge(['sportid', 'time', 'use_vo2max', 'is_track', 'typeid'], $this->AdditionalColumns);
    }

    /**
     * @param list<string> $columns
     */
    public function setAdditionalColumns(array $columns): void
    {
        $this->AdditionalColumns = $columns;
    }
}
