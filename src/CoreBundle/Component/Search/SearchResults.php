<?php

namespace Runalyze\Bundle\CoreBundle\Component\Search;

use Ajax;
use Icon;
use PDO;
use PDOforRunalyze;
use PDOStatement;
use Runalyze\Activity\Distance;
use Runalyze\Activity\Duration;
use Runalyze\Activity\Elevation;
use Runalyze\Activity\Energy;
use Runalyze\Activity\StrideLength;
use Runalyze\Activity\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Data\Weather\WindSpeed;
use Runalyze\Dataset\Configuration as DatasetConfiguration;
use Runalyze\Dataset\Context;
use Runalyze\Dataset\Query as DatasetQuery;
use Runalyze\Model\Activity\Entity;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Runalyze\View\Dataset\Table;
use Runalyze\View\Icon as DatasetIcon;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Runs the activity search and prepares the results table data for
 * templates/my/search_results.html.twig, replacing the legacy
 * SearchResults class. Query construction (conditions, order, limit) is
 * kept as it was, rendering of the dataset cells is still delegated to the
 * legacy dataset view. Must only be used after the legacy environment has
 * been bootstrapped (i.e. after constructing a Frontend instance).
 */
class SearchResults
{
    public const int MAX_LIMIT_FOR_MULTI_EDITOR = 100;

    private readonly TranslatorInterface $translator;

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

    private DatasetQuery $datasetQuery;

    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly PDOforRunalyze $db,
        private readonly RunalyzeConfigurationList $configuration,
        private readonly int $accountId,
        private readonly array $filters,
        private int $page = 0,
        private readonly bool $withResults = true,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();

        $this->resultsPerPage = (isset($this->filters['resultsPerPage']) && is_numeric($this->filters['resultsPerPage'])) ? $this->filters['resultsPerPage'] : 20;

        if ($this->withResults) {
            $this->initDataset();
            $this->searchTrainings();
        }
    }

    private function initDataset(): void
    {
        $this->datasetConfig = new DatasetConfiguration($this->db, $this->accountId, translator: $this->translator);
        $this->datasetQuery = new DatasetQuery($this->datasetConfig, $this->db, $this->accountId, $this->translator);

        $this->datasetConfig->activateAllKeys();
    }

    private function searchTrainings(): void
    {
        $parameters = [
            'accountId' => $this->accountId,
        ];
        $where = $this->getWhere($parameters);

        $this->totalNumberOfTrainings = $this->executeSearch(
            'SELECT COUNT(*) FROM `' . PREFIX . 'training` AS `t` ' . $this->joinRaceResultIfRequired() . ' ' . $where . ' LIMIT 1',
            $parameters
        )->fetchColumn();

        if (($this->page - 1) * $this->resultsPerPage > $this->totalNumberOfTrainings) {
            $this->page--;
        }

        $this->datasetQuery->resetJoins();

        $this->trainings = $this->executeSearch(
            'SELECT DISTINCT
				`t`.`id`,
				`t`.`time`
				' . (
                $this->multiEditorRequested() ? '' : ', ' . $this->datasetQuery->queryToSelectAllKeys() . ' ' . $this->datasetQuery->queryToSelectJoinedFields()
            ) . '
				' . $this->columnFromRaceResultIfRequired() . '
			FROM `' . PREFIX . 'training` AS `t`
			' . $this->joinRaceResultIfRequired() . '
			' . $this->datasetQuery->queryToJoinTables() . '
			' . $where . ' '
            . $this->datasetQuery->queryToGroupByActivity()
            . $this->getOrder() . $this->getLimit(),
            $parameters
        )->fetchAll();
    }

    /**
     * @param array<string, int> $parameters
     */
    private function executeSearch(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->db->prepare($sql);

        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }

        $statement->execute();

        return $statement;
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
            return 'LEFT JOIN `' . PREFIX . 'raceresult` AS `rr` ON `t`.`id` = `rr`.`activity_id`';
        }

        return '';
    }

    /**
     * @param array<string, int> $parameters
     */
    private function getWhere(array &$parameters): string
    {
        $conditions = ['`t`.`accountid` = :accountId'];

        $this->addSpecialConditions($conditions, $parameters);

        foreach ($this->allowedKeys as $key) {
            if (isset($this->filters[$key])) {
                if (is_array($this->filters[$key])) {
                    $this->addConditionForArray($key, $conditions);
                } elseif ((string) $this->filters[$key] !== '') {
                    $this->addConditionFor($key, $conditions);
                }
            }
        }

        $this->addConditionsForOrder($conditions);

        return $this->getEquipmentCondition() . $this->getTagCondition() . ' WHERE ' . implode(' AND ', array_unique($conditions));
    }

    /**
     * @param string[] $conditions
     * @param array<string, int> $parameters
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
            $this->addPaceCondition($conditions);
        }

        if (isset($this->filters['gradient']) && $this->filters['gradient'] != '') {
            $this->addGradientCondition($conditions);
        }

        if (isset($this->filters['is_race']) && $this->filters['is_race'] != '') {
            $this->addIsRaceCondition($conditions);
        }
    }

    /**
     * @param string[] $conditions
     */
    private function addPaceCondition(array &$conditions): void
    {
        $value = (int) round(new Duration($this->filters['pace'])->seconds());
        $sign = $this->signForKey('pace');

        $conditions[] = '`t`.`distance` > 0';
        $conditions[] = ($sign === '=' ? 'ROUND(`t`.`s`/`t`.`distance`)' : '`t`.`s`/`t`.`distance`') . ' ' . $sign . ' ' . $this->db->escape($value);
    }

    /**
     * @param string[] $conditions
     */
    private function addGradientCondition(array &$conditions): void
    {
        $value = 10 * (float) str_replace(',', '.', $this->filters['gradient']);

        $conditions[] = '`t`.`distance` > 0';
        $conditions[] = '`t`.`elevation` > 0';
        $conditions[] = '`t`.`elevation`/`t`.`distance` ' . $this->signForKey('gradient') . ' ' . $this->db->escape($value);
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
     * Add condition for array from select box
     *
     * @param string[] $conditions
     */
    private function addConditionForArray(string $key, array &$conditions): void
    {
        $array = array_map(
            fn ($value): int => (int) $value,
            $this->filters[$key]
        );

        $conditions[] = '`t`.`' . $key . '` IN(' . implode(',', $array) . ')';
    }

    /**
     * Add condition for single value
     *
     * @param string[] $conditions
     */
    private function addConditionFor(string $key, array &$conditions): void
    {
        $sign = (isset($this->filters['opt'][$key])) ? $this->signFor($this->filters['opt'][$key]) : '=';

        $value = $this->filters[$key];
        if ($key === 's') {
            $value = new Duration($value)->seconds();
        }

        if ($sign === ' LIKE ') {
            $conditions[] = '`t`.`' . $key . '` ' . $sign . ' "%' . $this->db->escape($value, false) . '%"';
        } else {
            $value = $this->transformValueForDatabase($key, $value);

            $conditions[] = '`t`.`' . $key . '` ' . $sign . ' ' . $this->db->escape($value);

            if ($sign === '<' || $sign === '<=') {
                if (in_array($key, $this->keysThatShouldIgnoreZero)) {
                    $conditions[] = '`t`.`' . $key . '` != 0';
                } elseif (in_array($key, $this->keysThatShouldIgnoreNull)) {
                    $conditions[] = '`t`.`' . $key . '` IS NOT NULL';
                }
            }
        }
    }

    private function transformValueForDatabase(string $key, mixed $value): float|int
    {
        if (in_array($key, ['distance', 'vertical_oscillation', 'vertical_ratio', 'stride_length', 'groundcontact_balance', 'fit_training_effect', 'fit_anaerobic_training_effect', 'kcal'], true)) {
            $value = (float) str_replace(',', '.', $value);
        }

        if ($key === 'elevation') {
            $value = new Elevation(translator: $this->translator)->setInPreferredUnit($value)
                ->meter();
        } elseif ($key === 'distance') {
            $value = new Distance(translator: $this->translator)->setInPreferredUnit($value)
                ->kilometer();
        } elseif ($key === 'percentage_hilly') {
            $value *= 0.01;
        } elseif ($key === 'vertical_oscillation' || $key === 'vertical_ratio') {
            $value *= 10;
        } elseif ($key === 'groundcontact_balance') {
            $value *= 100;
        } elseif ($key === 'stride_length') {
            $value = new StrideLength(translator: $this->translator)->setInPreferredUnit($value)
                ->cm();
        } elseif ($key === 'temperature') {
            $value = new Temperature(translator: $this->translator)->setInPreferredUnit($value)
                ->celsius();
        } elseif ($key === 'wind_speed') {
            $value = new WindSpeed(translator: $this->translator)->setInPreferredUnit($value)
                ->value();
        } elseif (($key === 'vo2max' || $key === 'vo2max_with_elevation')) {
            $value /= $this->configuration->getVO2maxCorrectionFactor();
        } elseif ($key === 'kcal') {
            $value = new Energy(translator: $this->translator)->setInPreferredUnit($value)
                ->kcal();
        } elseif ($key === 'fit_recovery_time') {
            $value *= 60;
        }

        return $value;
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
     *
     * @param mixed $postSign
     */
    private function signFor($postSign): string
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
     * @param array<string, int> $parameters
     */
    private function addTimeRangeCondition(array &$conditions, array &$parameters): void
    {
        $fromInput = $this->filters['date-from'];
        $toInput = $this->filters['date-to'];
        if ($toInput === '') {
            return;
        }

        $from = $this->parseSearchDate($fromInput);
        $to = $this->parseSearchDate($toInput);
        if ($from === null || $to === null || $to <= 0 || $from > $to) {
            $conditions[] = '1 = 0';
            return;
        }

        $conditions[] = '`t`.`time` BETWEEN :dateFrom AND :dateTo';
        $parameters['dateFrom'] = $from;
        $parameters['dateTo'] = $to + DAY_IN_S;
    }

    private function parseSearchDate(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^(\d{1,2})\.(\d{1,2})(?:\.(\d{1,4}))?\.?$/D', trim($value), $parts) !== 1) {
            return null;
        }

        $day = (int) $parts[1];
        $month = (int) $parts[2];
        $year = isset($parts[3]) ? (int) $parts[3] : (int) date('Y');
        // Keep the short-year convention used by mktime().
        $year = match (true) {
            $year <= 69 => $year + 2000,
            $year <= 100 => $year + 1900,
            default => $year,
        };
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $timestamp = LocalTime::mktime(0, 0, 0, $month, $day, $year);

        return $timestamp <= LocalTime::now() ? $timestamp : null;
    }

    /**
     * @param string[] $conditions
     * @param array<string, int> $parameters
     */
    private function addSportCondition(array &$conditions, array &$parameters): void
    {
        $sportIds = $this->filters['sportid'];

        if (! is_array($sportIds)) {
            $conditions[] = '`t`.`sportid` = :sportId';
            $parameters['sportId'] = (int) $sportIds;

            return;
        }

        if ($sportIds === []) {
            $conditions[] = '1 = 0';

            return;
        }

        $placeholders = [];
        foreach (array_values($sportIds) as $index => $sportId) {
            $name = 'sportId' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = (int) $sportId;
        }

        $conditions[] = '`t`.`sportid` IN (' . implode(', ', $placeholders) . ')';
    }

    private function getEquipmentCondition(): string
    {
        if (! isset($this->filters['equipmentid'])) {
            return '';
        }

        if (is_array($this->filters['equipmentid'])) {
            $array = array_map(
                fn ($value): int => (int) $value,
                $this->filters['equipmentid']
            );

            return 'INNER JOIN (SELECT `ae`.`activityid` FROM `' . PREFIX . 'activity_equipment` AS `ae` WHERE `ae`.`equipmentid` IN(' . implode(',', $array) . ')) AS `suba` ON `suba`.`activityid` = `t`.`id`';
        }

        return 'INNER JOIN `' . PREFIX . 'activity_equipment` AS `ae` ON `ae`.`activityid` = `t`.`id` AND `ae`.`equipmentid`="' . (int) $this->filters['equipmentid'] . '"';
    }

    private function getTagCondition(): string
    {
        if (! isset($this->filters['tagid'])) {
            return '';
        }

        if (is_array($this->filters['tagid'])) {
            $array = array_map(
                fn ($value): int => (int) $value,
                $this->filters['tagid']
            );

            return 'INNER JOIN (SELECT `at`.`activityid` FROM `' . PREFIX . 'activity_tag` AS `at` WHERE `at`.`tagid` IN(' . implode(',', $array) . ')) AS `subb` ON `subb`.`activityid` = `t`.`id`';
        }

        return 'INNER JOIN `' . PREFIX . 'activity_tag` AS `at` ON `at`.`activityid` = `t`.`id` AND `at`.`tagid`="' . (int) $this->filters['tagid'] . '"';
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

        if ($this->page <= 0) {
            $this->page = 1;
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
     * @return array<string, mixed> data for templates/my/search_results.html.twig
     */
    public function templateData(?SharedActivityUrlGenerator $sharedActivityUrls = null): array
    {
        if (! $this->withResults) {
            return [
                'withResults' => false,
            ];
        }

        $table = new Table($this->datasetConfig, $this->translator);

        return [
            'withResults' => true,
            'page' => $this->page,
            'showBack' => $this->page !== 1,
            'showNext' => $this->page * $this->resultsPerPage < $this->totalNumberOfTrainings,
            'backIcon' => Icon::$BACK,
            'nextIcon' => Icon::$NEXT,
            'foundText' => sprintf($this->translator->trans('Found %s activities'), $this->totalNumberOfTrainings),
            'columnLabels' => $table->codeForColumnLabels(new DatasetIcon(DatasetIcon::INFO)->code()),
            'rows' => $this->rowsForTemplate($table, $sharedActivityUrls),
            'paginationJs' => $this->paginationJs(),
        ];
    }

    /**
     * @return list<array{dateLink: string, cells: string}>
     */
    private function rowsForTemplate(Table $table, ?SharedActivityUrlGenerator $sharedActivityUrls): array
    {
        $rows = [];
        $context = new Context(new Entity(translator: $this->translator), $this->accountId, sharedActivityUrls: $sharedActivityUrls, translator: $this->translator);

        foreach ($this->trainings as $training) {
            $context->setActivityData($training);

            $rows[] = [
                'dateLink' => Ajax::trainingLink($training['id'], new LocalTime($training['time'], $this->translator)->format('d.m.Y'), true),
                'cells' => $table->codeForColumns($context),
            ];
        }

        return $rows;
    }

    private function paginationJs(): string
    {
        return Ajax::wrapJSforDocumentReady(
            '$("#search-back").click(function(){'
                . 'var $i = $("#search input[name=\'page\']");'
                . '$i.val( parseInt($i.val()) - 1 );'
                . '$("#search").submit();'
            . '});'
            . '$("#search-next").click(function(){'
                . 'var $i = $("#search input[name=\'page\']");'
                . '$i.val( parseInt($i.val()) + 1 );'
                . '$("#search").submit();'
            . '});'
        );
    }
}
