<?php

/**
 * This file contains class::PlotSumData
 * @package Runalyze\Plot
 */

use Runalyze\Activity\Distance;
use Runalyze\Calculation\BasicEndurance;
use Runalyze\Configuration;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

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

    private readonly TranslatorInterface $translator;

    public function __construct(
        InputBag $query,
        private readonly string $navigationUrl,
        private readonly string $type,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->ParamSportId = $query->getString('sportid');
        $this->ParamYear = $query->getString('y', self::LAST_12_MONTHS);
        $this->ParamGroup = $query->getString('group');
        $this->Analysis = $query->getString('analysis') === self::ANALYSIS_TRIMP ? self::ANALYSIS_TRIMP : self::ANALYSIS_DEFAULT;

        $sportid = $this->ParamSportId !== '' ? (int) $this->ParamSportId : Configuration::General($this->translator)->runningSport();

        $this->Year = $this->getRequestedYear();
        $this->Sport = \Runalyze\Context::Factory($this->translator)->sport($sportid);
        $this->initTimer();

        parent::__construct($this->getCSSid(), 800, 500, $this->translator);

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
            'plot_div' => $this->getDiv(),
            'plot_js' => $this->getJavaScript(),
            'info' => $this->showsTarget() ? HTML::info($this->translator->trans('Target is based on current marathon shape calculations.')) : '',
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
            $Code .= '<li class="with-submenu"><span class="link">' . $Menu['title'] . '</span><ul class="submenu">';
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
            $Current = $this->translator->trans('Total');
        } else {
            $Current = $this->translator->trans('By type');
        }

        $Links = [];
        $Links[] = $this->link($this->translator->trans('Total'), $this->Year, (int) $this->ParamSportId, '', $this->ParamGroup === '');
        $Links[] = $this->link($this->translator->trans('By type'), $this->Year, (int) $this->ParamSportId, 'types', $this->ParamGroup === 'types');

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
            $Current = $this->translator->trans('Distance/Duration');
        } else {
            $Current = $this->translator->trans('TRIMP');
        }

        $Links = [
            $this->link($this->translator->trans('Distance/Duration'), $this->Year, (int) $this->ParamSportId, $this->ParamGroup, $this->Analysis === self::ANALYSIS_DEFAULT, self::ANALYSIS_DEFAULT),
            $this->link($this->translator->trans('TRIMP'), $this->Year, (int) $this->ParamSportId, $this->ParamGroup, $this->Analysis === self::ANALYSIS_TRIMP, self::ANALYSIS_TRIMP),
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
        $Current = $this->translator->trans('All sports');
        $Links = [
            $this->link($this->translator->trans('All sports'), $this->Year, 0, 'sport', $this->ParamGroup === 'sport'),
            $this->link($this->translator->trans('Main sports'), $this->Year, 0, 'mainsport', $this->ParamGroup === 'mainsport'),
        ];

        $SportGroup = $this->ParamGroup === 'sport' ? 'types' : $this->ParamGroup;
        foreach (\Runalyze\Context::Factory($this->translator)->allSports() as $Sport) {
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
            $Current = $this->translator->trans('Last 6 months');
        } elseif ($this->Year === self::LAST_12_MONTHS) {
            $Current = $this->translator->trans('Last 12 months');
        } else {
            $Current = $this->Year;
        }

        $Links = [
            $this->link($this->translator->trans('Last 6 months'), self::LAST_6_MONTHS, (int) $this->ParamSportId, $this->ParamGroup, $this->Year === self::LAST_6_MONTHS),
            $this->link($this->translator->trans('Last 12 months'), self::LAST_12_MONTHS, (int) $this->ParamSportId, $this->ParamGroup, $this->Year === self::LAST_12_MONTHS),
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

        return Ajax::window('<li' . ($current ? ' class="active"' : '') . '><a href="' . $href . '">' . $text . '</a></li>');
    }

    abstract protected function initTimer(): void;

    abstract protected function getCSSid(): string;

    abstract protected function getTitle(): string;

    protected function getTitleAppendix(): string
    {
        if ($this->Year === self::LAST_6_MONTHS) {
            return $this->translator->trans('last 6 months');
        }

        if ($this->Year === self::LAST_12_MONTHS) {
            return $this->translator->trans('last 12 months');
        }

        return $this->Year;
    }

    abstract protected function getXLabels(): array;

    private function init()
    {
        $this->initData();
        $this->adjustDataForUnit();
        $this->setAxis();
        $this->setOptions();
    }

    protected function adjustDataForUnit()
    {
        if ($this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance) {
            $factor = Configuration::General($this->translator)->distanceUnitSystem()->distanceToPreferredUnitFactor();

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
                $this->addYUnit(1, Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit());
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
            $this->loadData();
            $this->setData();
        } else {
            $this->raiseError($this->translator->trans('There are no data for this timerange.'));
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
				`tr`.`accountid` = ' . SessionAccountHandler::getId() . ' AND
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

        $this->setYLimits(1, 0, Helper::ceilFor(max($values), 10));
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForSports()
    {
        $emptyData = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $Sports = [];
        $idMapping = [];

        foreach (\Runalyze\Context::Factory($this->translator)->allSports() as $Sport) {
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
            $altId = max(array_keys($Sports)) + 1;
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
            'name' => $this->translator->trans('without'),
            'data' => $emptyData,
        ]];

        foreach (\Runalyze\Context::Factory($this->translator)->typeForSport((int) $this->Sport->id()) as $Type) {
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
                'label' => $this->translator->trans('Races'),
                'data' => $KilometersCompetition,
            ];
            $this->Data[] = [
                'label' => $this->translator->trans('Training'),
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
            $BasicEndurance = new BasicEndurance($this->translator);
            $BasicEndurance->readSettingsFromConfiguration();

            $target = new Distance($this->factorForWeekKm() * $BasicEndurance->getTargetWeekKm(), translator: $this->translator);
            $labelKeys = array_keys($this->getXLabels());

            $this->addThreshold('y', round($target->valueInPreferredUnit()), '#999');
            $this->addAnnotation(end($labelKeys), round($target->valueInPreferredUnit()), $this->translator->trans('target:') . '&nbsp;' . $target->string(true, 0), 0, -10);
        }
    }

    /**
     * Add line for average
     */
    protected function addAverage()
    {
        $avg = $this->getAverage();

        if ($this->usesDistance && $this->Analysis === self::ANALYSIS_DEFAULT) {
            $avgDistance = new Distance($avg, translator: $this->translator);
            $avg = $avgDistance->valueInPreferredUnit();
            $string = $avgDistance->string(true, 0);
        } elseif ($this->Analysis === self::ANALYSIS_DEFAULT) {
            $string = $avg . ' h';
        } else {
            $string = $avg;
        }

        $this->addThreshold('y', $avg, '#999');
        $this->addAnnotation(-1, $avg, $this->translator->trans('avg:') . '&nbsp;' . $string, 0, -10);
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
