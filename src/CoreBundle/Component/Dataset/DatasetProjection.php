<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Dataset\Keys;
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
     * @param list<int> $keys
     * @return list<string>
     */
    protected function collectColumnsForKeys(array $keys): array
    {
        $columns = $this->defaultColumns();

        foreach ($keys as $key) {
            $KeyObject = Keys::get($key, $this->translator);

            if ($KeyObject->isInDatabase()) {
                if ($KeyObject->requiresJoin()) {
                    $joinDefinition = $KeyObject->joinDefinition($this->tablePrefix);

                    if (! array_key_exists($joinDefinition['column'], $this->JoinTables)) {
                        $this->JoinTables[$joinDefinition['column']] = $joinDefinition;
                    }
                } else {
                    $appendix = in_array($key, [Keys::VO2MAX_ICON, Keys::VO2MAX_VALUE], true)
                        ? ['vo2max', 'vo2max_with_elevation']
                        : $KeyObject->column();

                    if (is_array($appendix)) {
                        $columns = array_merge($columns, $appendix);
                    } else {
                        $columns[] = $appendix;
                    }
                }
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
