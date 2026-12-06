<?php

/**
 * This file contains class::PlotSumData
 * @package Runalyze\Plot
 */

use Runalyze\Activity\Distance;
use Runalyze\Calculation\BasicEndurance;
use Runalyze\Configuration;
use Runalyze\Model\Factory;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Plot sum data
 * @package Runalyze\Plot
 */
abstract class PlotSumData extends Plot
{
    /**
     * Key as year for last 6 months
     * @var string
     */
    public const LAST_6_MONTHS = 'last6months';

    /**
     * Key as year for last 12 months
     * @var string
     */
    public const LAST_12_MONTHS = 'last12months';

    /**
     * @var string
     */
    public const ANALYSIS_DEFAULT = 'kmorh';

    /**
     * @var string
     */
    public const ANALYSIS_TRIMP = 'trimp';

    /**
     * URL to window
     */
    public static string $URL = 'call/window.plotSumData.php';

    /**
     * Year
     */
    protected string $Year = '';

    /**
     * Sport
     */
    protected \Runalyze\Model\Sport\Entity $Sport;

    /**
     * Raw data from database
     */
    protected array $RawData = [];

    /**
     * First week/month/etc.
     */
    protected int $timerStart = 0;

    /**
     * Last week/month/etc.
     */
    protected int $timerEnd = 0;

    /**
     * Show distance instead of time?
     */
    protected bool $usesDistance = false;

    /**
     * Which analysis to show
     */
    protected string $Analysis;

    protected string $ParamSportId;

    protected string $ParamYear;

    protected string $ParamGroup;

    private readonly Factory $factory;

    private bool $validRange = false;

    private int $baseAverage = 0;

    /**
     * @var list<array{value: float, label: string, index: int}>
     */
    private array $chartLines = [];

    public function __construct(
        private readonly int $accountId,
        InputBag $query,
        private readonly string $navigationUrl,
        private readonly string $type
    ) {
        $this->ParamSportId = $query->getString('sportid');
        $this->ParamYear = $query->getString('y', self::LAST_12_MONTHS);
        $this->ParamGroup = $query->getString('group');
        $this->Analysis = $query->getString('analysis') === self::ANALYSIS_TRIMP ? self::ANALYSIS_TRIMP : self::ANALYSIS_DEFAULT;

        $sportid = $this->ParamSportId !== '' ? (int) $this->ParamSportId : Configuration::General()->runningSport();

        $this->Year = $this->getRequestedYear();
        $this->factory = new Factory($accountId);
        $this->Sport = $this->factory->sport($sportid);
        $this->initTimer();

        parent::__construct($this->getCSSid(), 800, 500);

        $this->init();
        $this->addAverage();
        $this->addTarget();
    }

    /**
     * Get requested year/key
     */
    protected function getRequestedYear(): int|string
    {
        if ($this->ParamYear === self::LAST_12_MONTHS || $this->ParamYear === self::LAST_6_MONTHS) {
            return $this->ParamYear;
        }

        return (int) $this->ParamYear;
    }

    /**
     * Data for the twig template shared/athlete/plot_sum_data.html.twig
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return [
            'navigation_menu' => $this->getNavigationMenu(),
            'title' => $this->getTitle() . ' ' . $this->getTitleAppendix(),
            'info' => $this->showsTarget() ? HTML::info(__('Target is based on current marathon shape calculations.')) : '',
        ];
    }

    /**
     * @return array{id: string, categories: list<string>, unit: string, minInterval: int|null, series: list<array{name: string, data: list<array{int, float}>, color?: string}>, lines: list<array{value: float, label: string, index: int}>}|null
     */
    public function chartData(): ?array
    {
        if (! $this->validRange || $this->Data === []) {
            return null;
        }

        $categories = [];
        foreach ($this->getXLabels() as [, $label]) {
            $categories[] = (string) $label;
        }

        $series = [];
        foreach ($this->Data as $data) {
            $points = [];
            foreach (array_values($data['data']) as $index => $value) {
                $points[] = [$index, (float) $value];
            }

            $series[] = [
                'name' => (string) $data['label'],
                'data' => $points,
                ...(isset($data['color']) ? [
                    'color' => (string) $data['color'],
                ] : []),
            ];
        }

        $isTrimp = $this->Analysis === self::ANALYSIS_TRIMP;

        return [
            'id' => $this->getCSSid(),
            'categories' => $categories,
            'unit' => $isTrimp ? '' : ($this->usesDistance ? Configuration::General()->distanceUnitSystem()->distanceUnit() : 'h'),
            'minInterval' => $isTrimp ? null : ($this->usesDistance ? 10 : 1),
            'series' => $series,
            'lines' => $this->chartLines,
        ];
    }

    /**
     * Get navigation
     */
    private function getNavigationMenu(): string
    {
        $Menus = [
            $this->getMenuLinksForGrouping(),
            $this->getMenuLinksForAnalysis(),
            $this->getMenuLinksForSports(),
            $this->getMenuLinksForYears(),
        ];

        if ($this->ParamGroup === 'sport' || $this->ParamGroup === 'mainsport') {
            unset($Menus[0]);
        }

        $Code = '<ul>';

        foreach ($Menus as $Menu) {
            $Code .= '<li class="with-submenu"><span class="link">' . htmlspecialchars($Menu['title'], ENT_QUOTES, 'UTF-8') . '</span><ul class="submenu">';
            $Code .= implode('', $Menu['links']);
            $Code .= '</ul></li>';
        }

        return $Code . '</ul>';
    }

    /**
     * @return array<string, string|string[]>
     */
    private function getMenuLinksForGrouping(): array
    {
        if ($this->ParamGroup === '') {
            $Current = __('Total');
        } else {
            $Current = __('By type');
        }

        $Links = [];
        $Links[] = $this->link(__('Total'), $this->Year, (int) $this->ParamSportId, '', $this->ParamGroup === '');
        $Links[] = $this->link(__('By type'), $this->Year, (int) $this->ParamSportId, 'types', $this->ParamGroup === 'types');

        return [
            'title' => $Current,
            'links' => $Links,
        ];
    }

    /**
     * @return array<string, string|string[]>
     */
    private function getMenuLinksForAnalysis(): array
    {
        if ($this->Analysis === self::ANALYSIS_DEFAULT) {
            $Current = __('Distance/Duration');
        } else {
            $Current = __('TRIMP');
        }

        $Links = [
            $this->link(__('Distance/Duration'), $this->Year, (int) $this->ParamSportId, $this->ParamGroup, $this->Analysis === self::ANALYSIS_DEFAULT, self::ANALYSIS_DEFAULT),
            $this->link(__('TRIMP'), $this->Year, (int) $this->ParamSportId, $this->ParamGroup, $this->Analysis === self::ANALYSIS_TRIMP, self::ANALYSIS_TRIMP),
        ];

        return [
            'title' => $Current,
            'links' => $Links,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getMenuLinksForSports(): array
    {
        $CurrentId = (int) $this->Sport->id();
        $Current = __('All sports');
        $Links = [
            $this->link(__('All sports'), $this->Year, 0, 'sport', $this->ParamGroup === 'sport'),
            $this->link(__('Main sports'), $this->Year, 0, 'mainsport', $this->ParamGroup === 'mainsport'),
        ];

        $SportGroup = $this->ParamGroup === 'sport' ? 'types' : $this->ParamGroup;
        foreach ($this->factory->allSports() as $Sport) {
            $id = (int) $Sport->id();
            $name = $Sport->name();
            if ($CurrentId === $id) {
                $Current = $name;
            }

            $Links[] = $this->link($name, $this->Year, $id, $SportGroup, $CurrentId === $id);
        }

        return [
            'title' => $Current,
            'links' => $Links,
        ];
    }

    /**
     * @return array<string, string|non-empty-list<string>>
     */
    private function getMenuLinksForYears(): array
    {
        if ($this->Year === self::LAST_6_MONTHS) {
            $Current = __('Last 6 months');
        } elseif ($this->Year === self::LAST_12_MONTHS) {
            $Current = __('Last 12 months');
        } else {
            $Current = $this->Year;
        }

        $Links = [
            $this->link(__('Last 6 months'), self::LAST_6_MONTHS, (int) $this->ParamSportId, $this->ParamGroup, $this->Year === self::LAST_6_MONTHS),
            $this->link(__('Last 12 months'), self::LAST_12_MONTHS, (int) $this->ParamSportId, $this->ParamGroup, $this->Year === self::LAST_12_MONTHS),
        ];

        for ($Y = date('Y'); $Y >= START_YEAR; $Y--) {
            $Links[] = $this->link($Y, $Y, (int) $this->ParamSportId, $this->ParamGroup, $Y == $this->Year);
        }

        return [
            'title' => $Current,
            'links' => $Links,
        ];
    }

    /**
     * Link to plot
     */
    private function link(string $text, string $year, int $sportid, string $group, bool $current = false, $analysis = false): string
    {
        if (! $analysis) {
            $analysis = $this->Analysis;
        }

        $query = http_build_query([
            'type' => $this->type,
            'y' => $year,
            'sportid' => $sportid,
            'group' => $group,
            'analysis' => $analysis,
        ]);
        $href = htmlspecialchars($this->navigationUrl . '?' . $query, ENT_QUOTES, 'UTF-8');

        return Ajax::window('<li' . ($current ? ' class="active"' : '') . '><a href="' . $href . '">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a></li>');
    }

    abstract protected function initTimer(): void;

    abstract protected function getCSSid(): string;

    abstract protected function getTitle(): string;

    protected function getTitleAppendix(): string
    {
        if ($this->Year === self::LAST_6_MONTHS) {
            return __('last 6 months');
        }

        if ($this->Year === self::LAST_12_MONTHS) {
            return __('last 12 months');
        }

        return $this->Year;
    }

    abstract protected function getXLabels(): array;

    private function init()
    {
        $this->initData();
        $this->baseAverage = $this->getAverage();
        $this->adjustDataForUnit();
        $this->setAxis();
        $this->setOptions();
    }

    protected function adjustDataForUnit()
    {
        if ($this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance) {
            $factor = Configuration::General()->distanceUnitSystem()->distanceToPreferredUnitFactor();

            if ($factor != 1) {
                foreach ($this->Data as $index => $plotData) {
                    $this->Data[$index]['data'] = array_map(fn ($v): float => $v * $factor, $this->Data[$index]['data']);
                }
            }
        }
    }

    private function setAxis()
    {
        $this->setXLabels($this->getXLabels());
        $this->addYAxis(1, 'left');

        if ($this->Analysis === self::ANALYSIS_DEFAULT) {
            if ($this->usesDistance) {
                $this->addYUnit(1, Configuration::General()->distanceUnitSystem()->distanceUnit());
                $this->setYTicks(1, 10, false);
            } else {
                $this->addYUnit(1, 'h');
                $this->setYTicks(1, 1, false);
            }
        }
    }

    private function setOptions()
    {
        $this->showBars(true);
        #        $this->setTitle($this->getTitle());

        $this->stacked();
    }

    private function initData()
    {
        if (time() != START_TIME && (
            ($this->Year >= START_YEAR && $this->Year <= date('Y') && time() != START_TIME)
            || $this->Year === self::LAST_6_MONTHS
            || $this->Year === self::LAST_12_MONTHS
        )) {
            $this->validRange = true;
            $this->loadData();
            $this->setData();
        } else {
            $this->raiseError(__('There are no data for this timerange.'));
        }
    }

    /**
     * Init to show year
     */
    private function loadData()
    {
        $whereSport = ($this->ParamGroup === 'sport' || $this->ParamGroup === 'mainsport') ? '' : '`sportid`=' . (int) $this->Sport->id() . ' AND';

        $this->usesDistance = $this->Sport->hasDistances();
        if ($this->ParamGroup !== 'sport' && $this->ParamGroup !== 'mainsport' && $this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance) {
            $num = DB::getInstance()->query('
				SELECT COUNT(*) FROM `' . PREFIX . 'training`
				WHERE
					`accountid` = ' . $this->accountId . ' AND
					' . $whereSport . '
					`distance` = 0 AND `s` > 0 AND
				' . $this->whereDate() . '
			')->fetchColumn();

            if ($num > 0) {
                $this->usesDistance = false;
            }
        }

        $this->RawData = DB::getInstance()->query(
            '
			SELECT
				`sportid`,
				`typeid`,
				(r.`official_time` IS NOT NULL )as `wk`,
				' . $this->dataSum() . ' as `sum`,
				' . $this->timer() . ' as `timer`
			FROM `' . PREFIX . 'training` tr
			    LEFT JOIN `' . PREFIX . 'raceresult` r ON tr.id = r.activity_id
			WHERE
				`tr`.`accountid` = ' . $this->accountId . ' AND
				' . $whereSport . '
				' . $this->whereDate() . '
			GROUP BY ' . $this->groupBy() . ', ' . $this->timer()
        )->fetchAll();
    }

    protected function whereDate(): string
    {
        if (is_numeric($this->Year)) {
            return "`time` BETWEEN UNIX_TIMESTAMP('" . (int) $this->Year . "-01-01') AND UNIX_TIMESTAMP('" . ((int) $this->Year + 1) . "-01-01')-1";
        }

        if ($this->Year === self::LAST_6_MONTHS) {
            return '`time` >= ' . $this->beginningOfLast6Months();
        }

        return '`time` >= ' . $this->beginningOfLast12Months();
    }

    abstract protected function beginningOfLast6Months(): int;

    abstract protected function beginningOfLast12Months(): int;

    /**
     * Sum data for query
     */
    private function dataSum(): string
    {
        if ($this->Analysis === self::ANALYSIS_TRIMP) {
            return 'SUM(`trimp`)';
        }

        if ($this->usesDistance) {
            return 'SUM(`distance`)';
        }

        return 'SUM(`s`)/3600';
    }

    /**
     * Timer table for query
     */
    abstract protected function timer(): string;

    /**
     * Group by table for query
     */
    private function groupBy(): string
    {
        if ($this->ParamGroup === 'sport' || $this->ParamGroup === 'mainsport') {
            return '`sportid`';
        }

        if ($this->ParamGroup === 'types') {
            return '`typeid`';
        }

        return 'wk';
    }

    private function setData()
    {
        if ($this->ParamGroup === 'sport' || $this->ParamGroup === 'mainsport') {
            $this->setDataForSports();
        } elseif ($this->ParamGroup === 'types') {
            $this->setDataForTypes();
        } else {
            $this->setDataForCompetitionAndTraining();
        }

        if ($this->RawData === []) {
            $this->setYLimits(1, 0, 10);
        } else {
            $this->setYLimitsFromData();
        }
    }

    private function setYLimitsFromData()
    {
        $values = [];

        foreach ($this->Data as $data) {
            foreach ($data['data'] as $i => $val) {
                if (! isset($values[$i])) {
                    $values[$i] = $val;
                } else {
                    $values[$i] += $val;
                }
            }
        }

        $this->setYLimits(1, 0, Helper::ceilFor(max([0, ...$values]), 10));
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForSports()
    {
        $emptyData = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $Sports = [];
        $idMapping = [];

        foreach ($this->factory->allSports() as $Sport) {
            if ($this->ParamGroup === 'mainsport' && ! $Sport->isMainSport()) {
                $idMapping[$Sport->id()] = -1;
            } else {
                $Sports[$Sport->id()] = [
                    'name' => $Sport->name(),
                    'data' => $emptyData,
                ];
                $idMapping[$Sport->id()] = $Sport->id();
            }
        }

        if ($this->ParamGroup === 'mainsport') {
            $altId = max([0, ...array_keys($Sports)]) + 1;
            $Sports[$altId] = [
                'name' => 'Alternative sports',
                'data' => $emptyData,
            ];

            foreach ($idMapping as $from => $to) {
                if ($to == -1) {
                    $idMapping[$from] = $altId;
                }
            }
        }

        foreach ($this->RawData as $dat) {
            if ($dat['timer'] >= $this->timerStart && $dat['timer'] <= $this->timerEnd) {
                $Sports[$idMapping[$dat['sportid']]]['data'][$dat['timer'] - $this->timerStart] += $dat['sum'];
            }
        }

        foreach ($Sports as $Sport) {
            $this->Data[] = [
                'label' => $Sport['name'] ?? '?',
                'data' => $Sport['data'],
            ];
        }
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForTypes()
    {
        $emptyData = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $Types = [[
            'name' => __('without'),
            'data' => $emptyData,
        ]];

        foreach ($this->factory->typeForSport((int) $this->Sport->id()) as $Type) {
            $name = ($Type->abbreviation() == '') ? $Type->name() : $Type->abbreviation();
            $Types[$Type->id()] = [
                'name' => $name,
                'data' => $emptyData,
            ];
        }

        foreach ($this->RawData as $dat) {
            if ($dat['timer'] >= $this->timerStart && $dat['timer'] <= $this->timerEnd) {
                $Types[isset($Types[$dat['typeid']]) ? $dat['typeid'] : 0]['data'][$dat['timer'] - $this->timerStart] = $dat['sum'];
            }
        }

        foreach ($Types as $Type) {
            $this->Data[] = [
                'label' => $Type['name'],
                'data' => $Type['data'],
            ];
        }
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForCompetitionAndTraining()
    {
        $Kilometers = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $KilometersCompetition = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $hasCompetitions = false;

        foreach ($this->RawData as $dat) {
            if ($dat['timer'] >= $this->timerStart && $dat['timer'] <= $this->timerEnd) {
                if ($dat['wk'] == 1) {
                    $KilometersCompetition[$dat['timer'] - $this->timerStart] = $dat['sum'];
                    $hasCompetitions = true;
                } else {
                    $Kilometers[$dat['timer'] - $this->timerStart] = $dat['sum'];
                }
            }
        }

        if ($hasCompetitions) {
            $this->Data[] = [
                'label' => __('Races'),
                'data' => $KilometersCompetition,
            ];
            $this->Data[] = [
                'label' => __('Training'),
                'data' => $Kilometers,
                'color' => '#E68617',
            ];
        } else {
            $this->Data[] = [
                'label' => $this->Sport->name(),
                'data' => $Kilometers,
                'color' => '#E68617',
            ];
        }
    }

    protected function showsTarget(): bool
    {
        return $this->Sport->getInternalProfileEnum() === SportProfile::RUNNING && $this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance;
    }

    /**
     * Add line for target
     */
    protected function addTarget()
    {
        if ($this->showsTarget()) {
            $BasicEndurance = new BasicEndurance();
            $BasicEndurance->readSettingsFromConfiguration();

            $target = new Distance($this->factorForWeekKm() * $BasicEndurance->getTargetWeekKm());
            $labelKeys = array_keys($this->getXLabels());

            $value = round($target->valueInPreferredUnit());
            $label = __('target:') . ' ' . $target->string(true, 0);
            $this->chartLines[] = [
                'value' => $value,
                'label' => $label,
                'index' => max(0, count($labelKeys) - 1),
            ];
            $this->addThreshold('y', $value, '#999');
            $this->addAnnotation(end($labelKeys), $value, $label, 0, -10);
        }
    }

    /**
     * Add line for average
     */
    protected function addAverage()
    {
        $avg = $this->baseAverage;

        if ($this->usesDistance && $this->Analysis === self::ANALYSIS_DEFAULT) {
            $avgDistance = new Distance($avg);
            $avg = $avgDistance->valueInPreferredUnit();
            $string = $avgDistance->string(true, 0);
        } elseif ($this->Analysis === self::ANALYSIS_DEFAULT) {
            $string = $avg . ' h';
        } else {
            $string = $avg;
        }

        $label = __('avg:') . ' ' . $string;
        $this->chartLines[] = [
            'value' => (float) $avg,
            'label' => $label,
            'index' => 0,
        ];
        $this->addThreshold('y', $avg, '#999');
        $this->addAnnotation(-1, $avg, $label, 0, -10);
    }

    protected function getAverage(): int
    {
        $sum = 0;

        foreach ($this->Data as $series) {
            foreach ($series['data'] as $value) {
                $sum += $value;
            }
        }

        return (int) round($sum / ($this->timerEnd - $this->timerStart + 1));
    }

    abstract protected function factorForWeekKm(): float;
}
