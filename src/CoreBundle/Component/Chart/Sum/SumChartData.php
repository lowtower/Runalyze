<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Sum;

use DB;
use HTML;
use Runalyze\Activity\Distance;
use Runalyze\Calculation\BasicEndurance;
use Runalyze\Configuration;
use Runalyze\Model\Factory;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Profile\Sport\SportProfile;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class SumChartData
{
    /**
     * Key as year for last 6 months
     */
    protected const string LAST_6_MONTHS = 'last6months';

    /**
     * Key as year for last 12 months
     */
    protected const string LAST_12_MONTHS = 'last12months';

    protected const string ANALYSIS_DEFAULT = 'kmorh';

    protected const string ANALYSIS_TRIMP = 'trimp';

    /**
     * @var list<array{label: string, data: array<int, int|float|numeric-string>, color?: string}>
     */
    private array $Data = [];

    /**
     * Year
     */
    protected string $Year;

    /**
     * Sport
     */
    protected SportEntity $Sport;

    /**
     * @var list<array{sportid: int, typeid: int|null, wk: int, sum: int|float|numeric-string, timer: int}>
     */
    protected array $RawData = [];

    /**
     * First week/month/etc.
     */
    protected int $timerStart;

    /**
     * Last week/month/etc.
     */
    protected int $timerEnd;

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

    private int $baseAverage;

    /**
     * @var list<array{value: float, label: string, index: int}>
     */
    private array $chartLines = [];

    private readonly int $startYear;

    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     */
    public function __construct(
        private readonly int $accountId,
        InputBag $query,
        private readonly string $navigationUrl,
        private readonly string $type,
        private readonly ?int $startTime,
        protected readonly TranslatorInterface $translator
    ) {
        $this->startYear = (int) date('Y', $startTime ?? time());
        $this->ParamSportId = $query->getString('sportid');
        $this->ParamYear = $query->getString('y', self::LAST_12_MONTHS);
        $this->ParamGroup = $query->getString('group');
        $this->Analysis = $query->getString('analysis') === self::ANALYSIS_TRIMP ? self::ANALYSIS_TRIMP : self::ANALYSIS_DEFAULT;

        $sportid = $this->ParamSportId !== '' ? (int) $this->ParamSportId : Configuration::General($this->translator)->runningSport();

        $this->Year = $this->getRequestedYear();
        $this->factory = new Factory($accountId, $this->translator);
        $this->Sport = $this->factory->sport($sportid);
        $this->initTimer();

        $this->init();
        $this->addAverage();
        $this->addTarget();
    }

    /**
     * Get requested year/key
     */
    private function getRequestedYear(): string
    {
        if ($this->ParamYear === self::LAST_12_MONTHS || $this->ParamYear === self::LAST_6_MONTHS) {
            return $this->ParamYear;
        }

        return (string) (int) $this->ParamYear;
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
            'info' => $this->showsTarget() ? HTML::info($this->translator->trans('Target is based on current marathon shape calculations.')) : '',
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
            $categories[] = $label;
        }

        $series = [];
        foreach ($this->Data as $data) {
            $points = [];
            foreach (array_values($data['data']) as $index => $value) {
                $points[] = [$index, (float) $value];
            }

            $series[] = [
                'name' => $data['label'],
                'data' => $points,
                ...(isset($data['color']) ? [
                    'color' => $data['color'],
                ] : []),
            ];
        }

        $isTrimp = $this->Analysis === self::ANALYSIS_TRIMP;

        return [
            'id' => $this->getCSSid(),
            'categories' => $categories,
            'unit' => $isTrimp ? '' : ($this->usesDistance ? Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit() : 'h'),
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
     * @return array{title: string, links: list<string>}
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
     * @return array{title: string, links: list<string>}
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
     * @return array{title: string, links: list<string>}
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
     * @return array{title: string, links: non-empty-list<string>}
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

        for ($Y = (int) date('Y'); $Y >= $this->startYear; $Y--) {
            $Links[] = $this->link((string) $Y, (string) $Y, (int) $this->ParamSportId, $this->ParamGroup, $Y == $this->Year);
        }

        return [
            'title' => $Current,
            'links' => $Links,
        ];
    }

    /**
     * Link to plot
     */
    private function link(string $text, string $year, int $sportid, string $group, bool $current = false, ?string $analysis = null): string
    {
        $analysis ??= $this->Analysis;

        $query = http_build_query([
            'type' => $this->type,
            'y' => $year,
            'sportid' => $sportid,
            'group' => $group,
            'analysis' => $analysis,
        ]);
        $href = htmlspecialchars($this->navigationUrl . '?' . $query, ENT_QUOTES, 'UTF-8');

        return '<li' . ($current ? ' class="active"' : '') . '><a class="window" href="' . $href . '">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</a></li>';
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

    /**
     * @return list<array{int, string}>
     */
    abstract protected function getXLabels(): array;

    private function init(): void
    {
        $this->initData();
        $this->baseAverage = $this->getAverage();
        $this->adjustDataForUnit();
    }

    private function adjustDataForUnit(): void
    {
        if ($this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance) {
            $factor = Configuration::General($this->translator)->distanceUnitSystem()->distanceToPreferredUnitFactor();

            if ($factor != 1) {
                foreach ($this->Data as $index => $plotData) {
                    $this->Data[$index]['data'] = array_map(fn (int|float|string $v): float => (float) $v * $factor, $this->Data[$index]['data']);
                }
            }
        }
    }

    private function initData(): void
    {
        if ($this->startTime !== null && (
            ($this->Year >= $this->startYear && $this->Year <= date('Y'))
            || $this->Year === self::LAST_6_MONTHS
            || $this->Year === self::LAST_12_MONTHS
        )) {
            $this->validRange = true;
            $this->loadData();
            $this->setData();
        }
    }

    /**
     * Init to show year
     */
    private function loadData(): void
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

    private function setData(): void
    {
        if ($this->ParamGroup === 'sport' || $this->ParamGroup === 'mainsport') {
            $this->setDataForSports();
        } elseif ($this->ParamGroup === 'types') {
            $this->setDataForTypes();
        } else {
            $this->setDataForCompetitionAndTraining();
        }
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForSports(): void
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
                'label' => $Sport['name'],
                'data' => $Sport['data'],
            ];
        }
    }

    /**
     * Set data to compare training and competition
     */
    private function setDataForTypes(): void
    {
        $emptyData = array_fill(0, $this->timerEnd - $this->timerStart + 1, 0);
        $Types = [[
            'name' => $this->translator->trans('without'),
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
                $typeId = $dat['typeid'] ?? 0;
                $Types[isset($Types[$typeId]) ? $typeId : 0]['data'][$dat['timer'] - $this->timerStart] = $dat['sum'];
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
    private function setDataForCompetitionAndTraining(): void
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

    private function showsTarget(): bool
    {
        return $this->Sport->getInternalProfileEnum() === SportProfile::RUNNING && $this->Analysis === self::ANALYSIS_DEFAULT && $this->usesDistance;
    }

    /**
     * Add line for target
     */
    private function addTarget(): void
    {
        if ($this->showsTarget()) {
            $BasicEndurance = new BasicEndurance($this->translator);
            $BasicEndurance->readSettingsFromConfiguration();

            $target = new Distance($this->factorForWeekKm() * $BasicEndurance->getTargetWeekKm(), translator: $this->translator);
            $labelKeys = array_keys($this->getXLabels());

            $value = round($target->valueInPreferredUnit());
            $label = $this->translator->trans('target:') . ' ' . $target->string(true, 0);
            $this->chartLines[] = [
                'value' => $value,
                'label' => $label,
                'index' => max(0, count($labelKeys) - 1),
            ];
        }
    }

    /**
     * Add line for average
     */
    private function addAverage(): void
    {
        $avg = $this->baseAverage;

        if ($this->usesDistance && $this->Analysis === self::ANALYSIS_DEFAULT) {
            $avgDistance = new Distance($avg, translator: $this->translator);
            $avg = $avgDistance->valueInPreferredUnit();
            $string = $avgDistance->string(true, 0);
        } elseif ($this->Analysis === self::ANALYSIS_DEFAULT) {
            $string = $avg . ' h';
        } else {
            $string = $avg;
        }

        $label = $this->translator->trans('avg:') . ' ' . $string;
        $this->chartLines[] = [
            'value' => (float) $avg,
            'label' => $label,
            'index' => 0,
        ];
    }

    private function getAverage(): int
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
