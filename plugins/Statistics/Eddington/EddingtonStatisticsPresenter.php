<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\Season;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Plugin\Statistics\StatisticsConfigurationInterface;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\DoctrinePluginConfigurationStorage;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class EddingtonStatisticsPresenter implements StatisticsInterface, StatisticsConfigurationInterface
{
    public const string KEY = 'RunalyzePluginStat_Eddington';

    private const int TOTAL = -1;

    public function __construct(
        private StatisticsFilterFactory $filterFactory,
        private SportRepository $sportRepository,
        private TrainingRepository $trainingRepository,
        private ConfigurationManager $configurationManager,
        private DoctrinePluginConfigurationStorage $configurationStorage,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Eddington number');
    }

    public function getIcon(): string
    {
        return 'ranking-star';
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Your Eddington numbers for distance, duration, elevation and TRIMP.');
    }

    public function getTemplate(): string
    {
        return '@Eddington/statistics.html.twig';
    }

    public function getConfigurationTemplate(): string
    {
        return '@Eddington/configuration.html.twig';
    }

    /**
     * @return array{sports: list<array{key: string, name: string, shown: bool}>}
     */
    public function getConfigurationData(Account $account, Plugin $installation): array
    {
        $shown = $this->shownSports($account, $installation);
        $sports = [];
        foreach ($this->sportRepository->findAllFor($account) as $sport) {
            $sports[] = [
                'key' => $this->settingKey($sport),
                'name' => $sport->getName(),
                'shown' => isset($shown[(int) $sport->getId()]),
            ];
        }

        return [
            'sports' => $sports,
        ];
    }

    public function updateConfiguration(Account $account, Plugin $installation, array $data): void
    {
        StatisticsInstallation::requireId($account, $installation, self::KEY);
        $values = [];
        foreach ($this->sportRepository->findAllFor($account) as $sport) {
            $key = $this->settingKey($sport);
            $values[$key] = isset($data[$key]) ? '1' : '0';
        }

        $this->configurationStorage->saveValues($installation, $values);
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $general = $this->configurationManager->getList($account)->getGeneral();
        $units = $general->getDistanceUnitSystem();
        $currentYear = (int) $this->filterFactory->todayFor($account)->format('Y');

        $sports = $this->shownSports($account, $installation);
        $days = [];
        foreach ($this->trainingRepository->findDailyTotalsFor($account, array_keys($sports)) as $day) {
            $days[$day['sport']][] = $day;
        }

        $sports = array_intersect_key($sports, $days);
        $requestedSport = filter_var($query->all()['sport'] ?? null, FILTER_VALIDATE_INT);
        $sport = $sports[$requestedSport] ?? $sports[$general->getMainSport()] ?? array_first($sports);

        $total = [];
        $beforeThisYear = [];
        $years = [];
        $seasons = [];
        $seasonLabels = [];
        foreach ($days[(int) $sport?->getId()] ?? [] as $day) {
            $date = new DateTimeImmutable('@' . $day['dayStart']);
            $dayYear = (int) $date->format('Y');
            $season = $sport?->hasOwnSeason() === true ? Season::containing($date, $sport->getSeasonStart()) : null;
            foreach (Metric::cases() as $metric) {
                $value = $metric->inUnit($day[$metric->value], $units);
                if ($value <= 0) {
                    continue;
                }

                $total[$metric->value][] = $value;
                $years[$dayYear][$metric->value][] = $value;
                if ($dayYear < $currentYear) {
                    $beforeThisYear[$metric->value][] = $value;
                }

                if ($season instanceof Season) {
                    $seasons[$season->firstYear][$metric->value][] = $value;
                    $seasonLabels[$season->firstYear] = $season->label();
                }
            }
        }

        krsort($years);
        krsort($seasons);

        $year = filter_var($query->all()['jahr'] ?? null, FILTER_VALIDATE_INT);
        $year = isset($years[$year]) ? (int) $year : self::TOTAL;
        $values = $years[$year] ?? $total;
        $previousNumbers = $this->numbers($year === self::TOTAL ? $beforeThisYear : $years[$year - 1] ?? []);

        $metrics = [];
        foreach (Metric::cases() as $metric) {
            if (isset($values[$metric->value])) {
                $unit = $metric->unit($units);
                $number = new EddingtonNumber($values[$metric->value]);
                $metrics[$metric->value] = [
                    'label' => $metric->label($this->translator),
                    'unit' => $unit,
                    'number' => $number,
                    'change' => $this->change($number->value, $previousNumbers[$metric->value] ?? null),
                    'chart' => $this->chart($metric, $values[$metric->value], $unit),
                ];
            }
        }

        return [
            'pluginId' => $installationId,
            'sports' => array_map(static fn (Sport $sport): string => $sport->getName(), $sports),
            'sport' => $sport?->getId(),
            'year' => $year,
            'yearOptions' => [
                self::TOTAL => $this->translator->trans('Total'),
            ] + array_combine(array_keys($years), array_map(strval(...), array_keys($years))),
            'currentYear' => $currentYear,
            'metrics' => $metrics,
            'columns' => array_values(array_map(fn (Metric $metric): array => [
                'key' => $metric->value,
                'label' => $metric->label($this->translator),
                'unit' => $metric->unit($units),
            ], array_filter(Metric::cases(), static fn (Metric $metric): bool => isset($total[$metric->value])))),
            'years' => $this->periods($years),
            'seasons' => $this->periods($seasons, $seasonLabels),
        ];
    }

    /**
     * @param array<int, array<string, list<float>>> $valuesByPeriod
     * @param array<int, string> $labels
     * @return list<array{label: string, numbers: array<string, array{value: int, change: ?string}>}>
     */
    private function periods(array $valuesByPeriod, array $labels = []): array
    {
        $numbers = array_map($this->numbers(...), $valuesByPeriod);
        $periods = [];
        foreach ($numbers as $firstYear => $numbersOfPeriod) {
            $row = [];
            foreach ($numbersOfPeriod as $metric => $number) {
                $row[$metric] = [
                    'value' => $number,
                    'change' => $this->change($number, $numbers[$firstYear - 1][$metric] ?? null),
                ];
            }

            $periods[] = [
                'label' => $labels[$firstYear] ?? (string) $firstYear,
                'numbers' => $row,
            ];
        }

        return $periods;
    }

    private function change(int $number, ?int $previous): ?string
    {
        if ($previous === null) {
            return null;
        }

        return $number === $previous ? '±0' : str_replace('-', '−', sprintf('%+d', $number - $previous));
    }

    /**
     * @param array<string, list<float>> $valuesByMetric
     * @return array<string, int>
     */
    private function numbers(array $valuesByMetric): array
    {
        return array_map(static fn (array $values): int => new EddingtonNumber($values)->value, $valuesByMetric);
    }

    /**
     * The last bar that reaches the line of the needed days is the Eddington number.
     *
     * @param list<float> $values
     * @return array{id: string, width: int, height: int, specification: string, cut: bool}
     * @throws JsonException
     */
    private function chart(Metric $metric, array $values, string $unit): array
    {
        $number = new EddingtonNumber($values)->value;
        // A single day with a very high value would make the bars around the number too narrow.
        $days = array_slice(DaysByValue::count($values), 0, max(50, 2 * $number), true);
        // Low values can have so many days that the line of the needed days would not be visible.
        $interval = max(5, (int) ceil($number * 0.3) * 5);
        $cut = $days[1] > 4 * $interval;
        $reached = [];
        $needed = [[0, 0]];
        foreach ($days as $value => $count) {
            $reached[] = [$value, $count];
            $needed[] = [$value, $value];
        }

        $chart = new ChartDefinition('eddington-chart-' . $metric->value, 960, 280, [
            // A category axis would start half a bar left of the first value, not at the origin.
            'type' => 'value',
            'containBars' => false,
            'min' => 0,
            'minInterval' => 1,
            'endsWithData' => true,
            'axisLine' => true,
            'splitLine' => false,
            'formatter' => [
                'decimals' => 0,
                'unit' => $unit,
            ],
        ], [[
            'min' => 0,
            'minInterval' => 1,
            'axisLine' => true,
            'splitLine' => true,
            ...($cut ? [
                'max' => 4 * $interval,
                'interval' => $interval,
            ] : []),
        ]], [
            [
                'name' => $this->translator->trans('Days reached'),
                'type' => 'bar',
                'color' => ChartColor::Blue,
                'highlightUntil' => $number,
                // The axis ends at the last value, which would cut its bar in half.
                'data' => array_slice($reached, 0, -1),
                'annotations' => $number === 0 ? [] : [[
                    'x' => $number,
                    'y' => min($days[$number], 3.5 * $interval),
                    'text' => (string) $number,
                ]],
            ],
            [
                'name' => $this->translator->trans('Days needed'),
                'color' => ChartColor::Text,
                'dotted' => true,
                'data' => $needed,
            ],
        ]);

        return [
            ...$chart->templateData(),
            'cut' => $cut,
        ];
    }

    /**
     * Sports without a setting are shown if they are standard sports with distances.
     *
     * @return array<int, Sport>
     */
    private function shownSports(Account $account, Plugin $installation): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $settings = $this->configurationStorage->loadForPlugins([$installationId])[$installationId] ?? [];
        $sports = [];
        foreach ($this->sportRepository->findAllFor($account) as $sport) {
            $isStandard = $sport->getDistances() && $sport->getInternalSport()->hasDistances();
            if (($settings[$this->settingKey($sport)] ?? ($isStandard ? '1' : '0')) === '1') {
                $sports[(int) $sport->getId()] = $sport;
            }
        }

        return $sports;
    }

    private function settingKey(Sport $sport): string
    {
        return 'sport_' . $sport->getId();
    }
}
