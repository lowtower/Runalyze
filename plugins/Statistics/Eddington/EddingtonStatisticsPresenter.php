<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\Season;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Plugin\Statistics\StatisticsInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class EddingtonStatisticsPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_Eddington';

    public function __construct(
        private SportRepository $sportRepository,
        private TrainingRepository $trainingRepository,
        private ConfigurationManager $configurationManager,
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

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Your Eddington numbers for distance, duration, elevation and TRIMP.');
    }

    public function getTemplate(): string
    {
        return '@Eddington/statistics.html.twig';
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $general = $this->configurationManager->getList($account)->getGeneral();
        $units = $general->getDistanceUnitSystem();

        $sports = $this->standardDistanceSports($account);
        $days = [];
        foreach ($this->trainingRepository->findDailyTotalsFor($account, array_keys($sports)) as $day) {
            $days[$day['sport']][] = $day;
        }

        $sports = array_intersect_key($sports, $days);
        $requestedSport = filter_var($query->all()['sport'] ?? null, FILTER_VALIDATE_INT);
        $sport = $sports[$requestedSport] ?? $sports[$general->getMainSport()] ?? array_first($sports);

        $total = [];
        $years = [];
        $seasons = [];
        foreach ($days[(int) $sport?->getId()] ?? [] as $day) {
            $date = new DateTimeImmutable('@' . $day['dayStart']);
            foreach (Metric::cases() as $metric) {
                $value = $metric->inUnit($day[$metric->value], $units);
                if ($value > 0) {
                    $total[$metric->value][] = $value;
                    $years[$date->format('Y')][$metric->value][] = $value;
                    if ($sport?->hasOwnSeason() === true) {
                        $seasons[Season::containing($date, $sport->getSeasonStart())->label()][$metric->value][] = $value;
                    }
                }
            }
        }

        krsort($years);
        krsort($seasons);

        $metrics = [];
        foreach (Metric::cases() as $metric) {
            if (isset($total[$metric->value])) {
                $unit = $metric->unit($units);
                $metrics[$metric->value] = [
                    'label' => $metric->label($this->translator),
                    'unit' => $unit,
                    'number' => new EddingtonNumber($total[$metric->value]),
                    'chart' => $this->chart($metric, $total[$metric->value], $unit),
                ];
            }
        }

        return [
            'pluginId' => $installationId,
            'sports' => array_map(static fn (Sport $sport): string => $sport->getName(), $sports),
            'sport' => $sport?->getId(),
            'metrics' => $metrics,
            'years' => array_map($this->numbers(...), $years),
            'seasons' => array_map($this->numbers(...), $seasons),
        ];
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
        $categories = [];
        $reached = [];
        $needed = [];
        foreach ($days as $value => $count) {
            $categories[] = rtrim($value . ' ' . $unit);
            $reached[] = [$value - 1, $count];
            $needed[] = [$value - 1, $value];
        }

        $chart = new ChartDefinition('eddington-chart-' . $metric->value, 960, 280, [
            'type' => 'category',
            'categories' => $categories,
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
                'highlightUntil' => $number - 1,
                'data' => $reached,
                'annotations' => $number === 0 ? [] : [[
                    'x' => $number - 1,
                    'y' => min($days[$number], 3.5 * $interval),
                    'text' => (string) $number,
                ]],
            ],
            [
                'name' => $this->translator->trans('Days needed'),
                'color' => ChartColor::Text,
                'data' => $needed,
            ],
        ]);

        return [
            ...$chart->templateData(),
            'cut' => $cut,
        ];
    }

    /**
     * @return array<int, Sport>
     */
    private function standardDistanceSports(Account $account): array
    {
        $sports = [];
        foreach ($this->sportRepository->findWithDistancesFor($account) as $sport) {
            if ($sport->getInternalSport()->hasDistances()) {
                $sports[(int) $sport->getId()] = $sport;
            }
        }

        return $sports;
    }
}
