<?php

namespace App\Component\Search;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Value\Duration;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetConfigurationLoader;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetProjection;
use App\Component\Dataset\DatasetTable;
use App\Component\Dataset\DbalDatasetMetadata;
use App\Component\Date\LocalTime;
use App\Component\Unit\PaceUnit;
use App\Services\Activity\SharedActivityUrlGenerator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Result;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Runs the activity search and prepares the results table data for
 * templates/search/results.html.twig, replacing the legacy
 * SearchResults class. Search statements, dataset configuration and metadata use DBAL;
 * individual dataset keys still use the legacy value formatters.
 */
class SearchResults
{
    public const int MAX_LIMIT_FOR_MULTI_EDITOR = 100;

    private const int SECONDS_PER_DAY = 86400;

    /**
     * In the order of their display.
     *
     * @var list<DatasetKey>
     */
    private const array PRIMARY_KEYS = [
        DatasetKey::Setting,
        DatasetKey::Sport,
        DatasetKey::Title,
        DatasetKey::Distance,
        DatasetKey::Duration,
        DatasetKey::Pace,
        DatasetKey::Elevation,
        DatasetKey::Energy,
        DatasetKey::HeartrateAverage,
        DatasetKey::VO2maxIcon,
        DatasetKey::VO2maxValue,
        DatasetKey::Trimp,
    ];

    /**
     * Keys that are valid for 'sort by' and for any condition.
     * sportid and time are valid anyway, they don't need to be set here.
     * Keys are sorted as in structure.sql
     *
     * @var list<string>
     */
    private array $allowedKeys = [
        'typeid',
        'is_public',
        'is_track',
        'distance',
        's',
        'elapsed_time',
        'elevation',
        'climb_score',
        'percentage_hilly',
        'kcal',
        'pulse_avg',
        'pulse_max',
        'pulse_avg_active',
        'vo2max',
        'vo2max_with_elevation',
        'use_vo2max',
        'fit_vo2max_estimate',
        'fit_recovery_time',
        'fit_hrv_analysis',
        'fit_training_effect',
        'fit_anaerobic_training_effect',
        'fit_performance_condition',
        'rpe',
        'trimp',
        'cadence',
        'power',
        'total_strokes',
        'swolf',
        'stride_length',
        'groundcontact',
        'groundcontact_balance',
        'vertical_oscillation',
        'vertical_ratio',
        'avg_impact_gs_left',
        'avg_impact_gs_right',
        'avg_braking_gs_left',
        'avg_braking_gs_right',
        'avg_footstrike_type_left',
        'avg_footstrike_type_right',
        'avg_pronation_excursion_left',
        'avg_pronation_excursion_right',
        'temperature',
        'wind_speed',
        'wind_deg',
        'humidity',
        'pressure',
        'is_night',
        'weatherid',
        'route',
        'title',
        'partner',
        'notes',
        'avg_respiration_rate',
    ];

    /**
     * The following keys will add an IS NOT NULL condition if they have a condition (or order by)
     *
     * @var list<string>
     */
    private array $keysThatShouldIgnoreNull = [
        'avg_impact_gs_left',
        'avg_impact_gs_right',
        'avg_braking_gs_left',
        'avg_braking_gs_right',
        'avg_footstrike_type_left',
        'avg_footstrike_type_right',
        'avg_pronation_excursion_left',
        'avg_pronation_excursion_right',
        'climb_score',
        'percentage_hilly',
        'fit_training_effect',
        'fit_anaerobic_training_effect',
        'fit_performance_condition',
        'rpe',
        'temperature',
        'wind_speed',
        'wind_deg',
        'humidity',
        'pressure',
        'avg_respiration_rate',
    ];

    /**
     * The following keys will add a != 0 condition if they have a condition (or order by)
     *
     * @var list<string>
     */
    private array $keysThatShouldIgnoreZero = [
        'distance',
        'pulse_avg',
        'pulse_max',
        'pulse_avg_active',
        'vo2max',
        'fit_vo2max_estimate',
        'fit_recovery_time',
        'fit_hrv_analysis',
        'cadence',
        'power',
        'total_strokes',
        'swolf',
        'stride_length',
        'groundcontact',
        'groundcontact_balance',
        'vertical_oscillation',
        'vertical_ratio',
    ];

    /**
     * @var list<array<string, mixed>>
     */
    private array $trainings = [];

    private int $totalNumberOfTrainings = 0;

    private readonly int $resultsPerPage;

    private DatasetConfiguration $datasetConfig;

    private DatasetProjection $datasetProjection;

    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly Connection $db,
        private readonly RunalyzeConfigurationList $configuration,
        private readonly int $accountId,
        private readonly string $tablePrefix,
        private readonly array $filters,
        private readonly TranslatorInterface $translator,
        private readonly int $currentTimestamp,
        private int $page = 0,
        private readonly bool $withResults = true
    ) {
        $this->resultsPerPage = isset($this->filters['resultsPerPage']) && is_numeric($this->filters['resultsPerPage']) ? max(1, (int) $this->filters['resultsPerPage']) : 20;

        if ($this->withResults) {
            $this->initDataset();
            $this->searchTrainings();
        }
    }

    private function initDataset(): void
    {
        $this->datasetConfig = new DatasetConfigurationLoader($this->db, $this->translator, $this->tablePrefix)->load($this->accountId);
        $this->datasetProjection = new DatasetProjection($this->datasetConfig, $this->translator, $this->tablePrefix);

        $this->datasetConfig->activateAllKeys();
    }

    private function searchTrainings(): void
    {
        $parameters = [
            'accountId' => $this->accountId,
        ];
        $where = $this->getWhere($parameters);

        $this->totalNumberOfTrainings = (int) $this->executeSearch(
            'SELECT COUNT(DISTINCT `t`.`id`) FROM `' . $this->tablePrefix . 'training` AS `t` ' . $this->joinRaceResultIfRequired() . ' ' . $where . ' LIMIT 1',
            $parameters
        )->fetchOne();

        $lastPage = (int) ceil($this->totalNumberOfTrainings / $this->resultsPerPage);
        $this->page = max(1, min($this->page, $lastPage));

        $this->datasetProjection->resetJoins();

        $this->trainings = $this->executeSearch(
            'SELECT DISTINCT
				`t`.`id`,
				`t`.`time`
				' . (
                $this->multiEditorRequested() ? '' : ', ' . $this->datasetProjection->queryToSelectAllKeys() . ' ' . $this->datasetProjection->queryToSelectJoinedFields()
            ) . '
				' . $this->columnFromRaceResultIfRequired() . '
			FROM `' . $this->tablePrefix . 'training` AS `t`
			' . $this->joinRaceResultIfRequired() . '
			' . $this->datasetProjection->queryToJoinTables() . '
			' . $where . ' '
            . $this->datasetProjection->queryToGroupByActivity()
            . $this->getOrder() . $this->getLimit(),
            $parameters
        )->fetchAllAssociative();
    }

    /**
     * @param array<string, int|float|string> $parameters
     */
    private function executeSearch(string $sql, array $parameters): Result
    {
        $types = [];
        foreach ($parameters as $name => $value) {
            $types[$name] = is_int($value) ? ParameterType::INTEGER : ParameterType::STRING;
            if (is_float($value)) {
                $parameters[$name] = (string) $value;
            }
        }

        return $this->db->executeQuery($sql, $parameters, $types);
    }

    private function columnFromRaceResultIfRequired(): string
    {
        if (isset($this->filters['is_race']) && $this->filters['is_race'] != '') {
            return ', `rr`.`activity_id`';
        }

        return '';
    }

    private function joinRaceResultIfRequired(): string
    {
        if (isset($this->filters['is_race']) && $this->filters['is_race'] != '') {
            return 'LEFT JOIN `' . $this->tablePrefix . 'raceresult` AS `rr` ON `t`.`id` = `rr`.`activity_id`';
        }

        return '';
    }

    /**
     * @param array<string, int|float|string> $parameters
     */
    private function getWhere(array &$parameters): string
    {
        $conditions = ['`t`.`accountid` = :accountId'];

        $this->addSpecialConditions($conditions, $parameters);

        foreach ($this->allowedKeys as $key) {
            if (isset($this->filters[$key])) {
                if (is_array($this->filters[$key])) {
                    $this->addConditionForArray($key, $conditions, $parameters);
                } elseif (is_scalar($this->filters[$key]) && (string) $this->filters[$key] !== '') {
                    $this->addConditionFor($key, $conditions, $parameters);
                }
            }
        }

        $this->addConditionsForOrder($conditions);

        $this->addAssociationCondition('equipmentid', 'activity_equipment', $conditions, $parameters);
        $this->addAssociationCondition('tagid', 'activity_tag', $conditions, $parameters);

        return ' WHERE ' . implode(' AND ', array_unique($conditions));
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addSpecialConditions(array &$conditions, array &$parameters): void
    {
        if (isset($this->filters['sportid'])) {
            $this->addSportCondition($conditions, $parameters);
        }

        if (isset($this->filters['date-from']) && isset($this->filters['date-to'])) {
            $this->addTimeRangeCondition($conditions, $parameters);
        }

        if (isset($this->filters['pace']) && $this->filters['pace'] != '') {
            $this->addPaceCondition($conditions, $parameters);
        }

        if (isset($this->filters['gradient']) && $this->filters['gradient'] != '') {
            $this->addGradientCondition($conditions, $parameters);
        }

        if (isset($this->filters['is_race']) && $this->filters['is_race'] != '') {
            $this->addIsRaceCondition($conditions);
        }
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addPaceCondition(array &$conditions, array &$parameters): void
    {
        if (! is_scalar($this->filters['pace'])) {
            $conditions[] = '1 = 0';

            return;
        }

        $parameters['pace'] = (int) round(new Duration((string) $this->filters['pace'])->seconds());
        $sign = $this->signForKey('pace');

        $conditions[] = '`t`.`distance` > 0';
        $conditions[] = ($sign === '=' ? 'ROUND(`t`.`s`/`t`.`distance`)' : '`t`.`s`/`t`.`distance`') . ' ' . $sign . ' :pace';
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addGradientCondition(array &$conditions, array &$parameters): void
    {
        if (! is_scalar($this->filters['gradient'])) {
            $conditions[] = '1 = 0';

            return;
        }

        $parameters['gradient'] = 10 * (float) str_replace(',', '.', (string) $this->filters['gradient']);

        $conditions[] = '`t`.`distance` > 0';
        $conditions[] = '`t`.`elevation` > 0';
        $conditions[] = '`t`.`elevation`/`t`.`distance` ' . $this->signForKey('gradient') . ' :gradient';
    }

    /**
     * @param string[] $conditions
     */
    private function addIsRaceCondition(array &$conditions): void
    {
        if ($this->filters['is_race'] == 1) {
            $conditions[] = '`rr`.`activity_id` IS NOT NULL';
        } else {
            $conditions[] = '`rr`.`activity_id` IS NULL';
        }
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addConditionForArray(string $key, array &$conditions, array &$parameters): void
    {
        $placeholders = $this->bindIntegerList($this->filters[$key], 'filter_' . $key, $parameters);
        $conditions[] = $placeholders === '' ? '1 = 0' : '`t`.`' . $key . '` IN (' . $placeholders . ')';
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addConditionFor(string $key, array &$conditions, array &$parameters): void
    {
        $sign = $this->signForKey($key);
        $value = (string) $this->filters[$key];
        $name = 'filter_' . $key;

        if ($sign === ' LIKE ') {
            $parameters[$name] = '%' . $value . '%';
        } elseif (in_array($key, ['route', 'title', 'partner', 'notes'], true)) {
            $parameters[$name] = $value;
        } else {
            if ($key === 's') {
                $value = new Duration($value)->seconds();
            } else {
                $value = str_replace(',', '.', $value);
                if (! is_numeric($value)) {
                    $conditions[] = '1 = 0';

                    return;
                }
            }

            $parameters[$name] = $this->transformValueForDatabase($key, $value + 0);
        }

        $conditions[] = '`t`.`' . $key . '` ' . $sign . ' :' . $name;

        if ($sign === '<' || $sign === '<=') {
            if (in_array($key, $this->keysThatShouldIgnoreZero, true)) {
                $conditions[] = '`t`.`' . $key . '` != 0';
            } elseif (in_array($key, $this->keysThatShouldIgnoreNull, true)) {
                $conditions[] = '`t`.`' . $key . '` IS NOT NULL';
            }
        }
    }

    private function transformValueForDatabase(string $key, float|int $value): float|int
    {
        $units = $this->configuration->getUnitSystem();

        return match ($key) {
            'distance' => $units->getDistanceUnit()->toBaseUnit($value),
            'elevation' => (int) round(1000 * $units->getElevationUnit()->toBaseUnit($value)),
            'stride_length' => (int) round(100000 * $units->getStrideLengthUnit()->toBaseUnit($value)),
            'temperature' => round($units->getTemperatureUnit()->toBaseUnit($value), 2),
            'wind_speed' => PaceUnit::KilometerPerHour->fromBaseUnit($units->getWindSpeedUnit()->toBaseUnit($value)),
            'kcal' => (int) round($units->getEnergyUnit()->toBaseUnit($value)),
            'percentage_hilly' => $value * 0.01,
            'vertical_oscillation', 'vertical_ratio' => $value * 10,
            'groundcontact_balance' => $value * 100,
            'vo2max', 'vo2max_with_elevation' => $value / $this->configuration->getVO2maxCorrectionFactor(),
            'fit_recovery_time' => $value * 60,
            default => $value,
        };
    }

    private function signForKey(string $key): string
    {
        if (isset($this->filters['opt'][$key])) {
            return $this->signFor($this->filters['opt'][$key]);
        }

        return '=';
    }

    /**
     * Equality sign
     */
    private function signFor(mixed $postSign): string
    {
        return match ($postSign) {
            'is' => '=',
            'gt' => '>',
            'ge' => '>=',
            'le' => '<=',
            'lt' => '<',
            'ne' => '!=',
            'like' => ' LIKE ',
            default => '=',
        };
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addTimeRangeCondition(array &$conditions, array &$parameters): void
    {
        $fromInput = $this->filters['date-from'];
        $toInput = $this->filters['date-to'];
        if ($toInput === '') {
            return;
        }

        $now = LocalTime::fromServerTime($this->currentTimestamp);
        $from = $this->parseSearchDate($fromInput, $now);
        $to = $this->parseSearchDate($toInput, $now);
        if ($from === null || $to === null || $to <= 0 || $from > $to) {
            $conditions[] = '1 = 0';
            return;
        }

        $conditions[] = '`t`.`time` BETWEEN :dateFrom AND :dateTo';
        $parameters['dateFrom'] = $from;
        $parameters['dateTo'] = $to + self::SECONDS_PER_DAY;
    }

    private function parseSearchDate(mixed $value, LocalTime $now): ?int
    {
        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $isoParts) === 1) {
            $value = $isoParts[3] . '.' . $isoParts[2] . '.' . $isoParts[1];
        }

        if (! is_string($value) || preg_match('/^(\d{1,2})\.(\d{1,2})(?:\.(\d{1,4}))?\.?$/D', trim($value), $parts) !== 1) {
            return null;
        }

        $day = (int) $parts[1];
        $month = (int) $parts[2];
        $year = isset($parts[3]) ? (int) $parts[3] : (int) $now->format('Y');
        // Keep the short-year convention used by mktime().
        $year = match (true) {
            $year <= 69 => $year + 2000,
            $year <= 100 => $year + 1900,
            default => $year,
        };
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $timestamp = (int) gmmktime(0, 0, 0, $month, $day, $year);

        return $timestamp <= $now->getTimestamp() ? $timestamp : null;
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addSportCondition(array &$conditions, array &$parameters): void
    {
        $sportIds = $this->filters['sportid'];

        if (! is_array($sportIds)) {
            $conditions[] = '`t`.`sportid` = :sportId';
            $parameters['sportId'] = (int) $sportIds;

            return;
        }

        $placeholders = $this->bindIntegerList($sportIds, 'sportId', $parameters);
        $conditions[] = $placeholders === '' ? '1 = 0' : '`t`.`sportid` IN (' . $placeholders . ')';
    }

    /**
     * @param array<mixed> $values
     * @param array<string, int|float|string> $parameters
     */
    private function bindIntegerList(array $values, string $prefix, array &$parameters): string
    {
        $placeholders = [];
        foreach (array_values($values) as $index => $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $name = $prefix . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = (int) $value;
        }

        return implode(', ', $placeholders);
    }

    /**
     * @param string[] $conditions
     * @param array<string, int|float|string> $parameters
     */
    private function addAssociationCondition(string $key, string $table, array &$conditions, array &$parameters): void
    {
        if (! isset($this->filters[$key])) {
            return;
        }

        $values = is_array($this->filters[$key]) ? $this->filters[$key] : [$this->filters[$key]];
        $placeholders = $this->bindIntegerList($values, $key, $parameters);
        $conditions[] = $placeholders === ''
            ? '1 = 0'
            : 'EXISTS (SELECT 1 FROM `' . $this->tablePrefix . $table . '` AS `association` WHERE `association`.`activityid` = `t`.`id` AND `association`.`' . $key . '` IN (' . $placeholders . '))';
    }

    private function getOrder(): string
    {
        $requestedOrder = $this->filters['search-sort-order'] ?? null;
        $order = is_string($requestedOrder) && strtoupper(trim($requestedOrder)) === 'ASC' ? 'ASC' : 'DESC';

        $sortBy = $this->filters['search-sort-by'] ?? null;
        if (is_string($sortBy)) {
            if ($sortBy === 'vo2max' && $this->configuration->getVO2max()->useCorrectionForElevation()) {
                return ' ORDER BY IF(`t`.`vo2max_with_elevation`>0, `t`.`vo2max_with_elevation`, `t`.`vo2max`) ' . $order;
            }

            if ($sortBy === 'pace') { // addConditionsForOrder() guarantees that distance > 0
                return ' ORDER BY `t`.`s`/`t`.`distance` ' . $order;
            }

            if ($sortBy === 'gradient') { // addConditionsForOrder() guarantees that distance > 0
                return ' ORDER BY `t`.`elevation`/`t`.`distance` ' . $order;
            }

            if ($sortBy === 'flight_time') {
                return ' ORDER BY (30000/`t`.`cadence` - `t`.`groundcontact`) ' . $order;
            }

            if ($sortBy === 'flight_ratio') {
                return ' ORDER BY (1 - `t`.`cadence` * `t`.`groundcontact` / 30000) ' . $order;
            }

            if (in_array($sortBy, $this->allowedKeys, true)) {
                return ' ORDER BY `t`.`' . $sortBy . '` ' . $order;
            }
        }

        return ' ORDER BY `t`.`time` ' . $order;
    }

    /**
     * Add additional conditions for order
     *
     * @param string[] $conditions
     */
    private function addConditionsForOrder(array &$conditions): void
    {
        $sortBy = $this->filters['search-sort-by'] ?? null;
        if (! is_string($sortBy)) {
            return;
        }

        if ($sortBy === 'pace') {
            $conditions[] = '`t`.`distance` > 0';
        } elseif ($sortBy === 'gradient') {
            $conditions[] = '`t`.`distance` > 0';
            $conditions[] = '`t`.`elevation` > 0';
        } elseif ($sortBy === 'flight_time' || $sortBy === 'flight_ratio') {
            $conditions[] = '`t`.`cadence` > 0';
            $conditions[] = '`t`.`groundcontact` > 0';
        } elseif (in_array($sortBy, $this->keysThatShouldIgnoreZero, true)) {
            $conditions[] = '`t`.`' . $sortBy . '` != 0';
        } elseif (in_array($sortBy, $this->keysThatShouldIgnoreNull, true)) {
            $conditions[] = '`t`.`' . $sortBy . '` IS NOT NULL';
        }
    }

    private function getLimit(): string
    {
        if ($this->multiEditorRequested()) {
            return ' LIMIT ' . self::MAX_LIMIT_FOR_MULTI_EDITOR;
        }

        $limit = ($this->page - 1) * $this->resultsPerPage;

        return ' LIMIT ' . $limit . ',' . $this->resultsPerPage;
    }

    public function multiEditorRequested(): bool
    {
        return isset($this->filters['send-to-multi-editor']);
    }

    /**
     * @return list<int>
     */
    public function getIdsForMultiEditor(): array
    {
        return array_map(fn (array $data): int => (int) $data['id'], $this->trainings);
    }

    /**
     * @return array<string, mixed> data for templates/search/results.html.twig
     */
    public function templateData(?SharedActivityUrlGenerator $sharedActivityUrls = null): array
    {
        if (! $this->withResults) {
            return [
                'withResults' => false,
            ];
        }

        $table = new DatasetTable($this->datasetConfig, $this->translator);

        return [
            'withResults' => true,
            'page' => $this->page,
            'showBack' => $this->page !== 1,
            'showNext' => $this->page * $this->resultsPerPage < $this->totalNumberOfTrainings,
            'foundText' => sprintf($this->translator->trans('Found %s activities'), $this->totalNumberOfTrainings),
            'columnLabels' => $this->columnsForTemplate($table),
            'rows' => $this->rowsForTemplate($table, $sharedActivityUrls),
            'weatherAttribution' => $table->weatherAttribution(),
        ];
    }

    /**
     * Columns with a position are visible at first glance, all others are additional details.
     *
     * @return list<array{label: string, short_label: string|Markup, position: int|null}>
     */
    private function columnsForTemplate(DatasetTable $table): array
    {
        return array_map(static function (array $column, DatasetKey $key): array {
            $position = array_search($key, self::PRIMARY_KEYS, true);

            return [
                'label' => $column['label'],
                'short_label' => $key === DatasetKey::Title ? '' : $column['short_label'],
                'position' => $position === false ? null : $position,
            ];
        }, $table->columnLabels(), $this->datasetConfig->activeKeys());
    }

    /**
     * @return list<array{activityId: int, date: string, cells: list<array{class: string, style: string, content: string|Markup|CellTemplate}>}>
     */
    private function rowsForTemplate(DatasetTable $table, ?SharedActivityUrlGenerator $sharedActivityUrls): array
    {
        $rows = [];
        $metadata = new DbalDatasetMetadata($this->db, $this->accountId, $this->tablePrefix);
        $context = new DatasetContext(new ActivityDetails([], $this->translator), $this->translator, $metadata, sharedActivityUrls: $sharedActivityUrls, configuration: $this->configuration);

        foreach ($this->trainings as $training) {
            $context->setActivityData($training);

            $rows[] = [
                'activityId' => (int) $training['id'],
                'date' => new LocalTime($training['time'])->format('d.m.Y'),
                'cells' => $table->cells($context),
            ];
        }

        return $rows;
    }
}
