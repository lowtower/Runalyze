<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\Season;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Plugin\Statistics\StatisticsFilterFactory;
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
        private StatisticsFilterFactory $filterFactory,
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
        return $this->translator->trans('Your Eddington number for each sport: in total, per year and per season.');
    }

    public function getTemplate(): string
    {
        return '@Eddington/statistics.html.twig';
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $units = $this->configurationManager->getList($account)->getGeneral()->getDistanceUnitSystem();
        $today = $this->filterFactory->todayFor($account);
        $currentYear = (int) $today->format('Y');

        $sports = $this->standardDistanceSports($account);
        $total = [];
        $years = [];
        $seasons = [];
        $seasonLabels = [];
        foreach ($this->trainingRepository->findDailyDistancesFor($account, array_keys($sports)) as $day) {
            $date = new DateTimeImmutable('@' . $day['dayStart']);
            // Distances are stored in steps of 10 m, so 10 miles are stored as 16.09 km, which is 9.998 miles.
            $distance = round($day['distance'] * $units->distanceToPreferredUnitFactor(), 2);

            $total[$day['sport']][] = $distance;
            $years[(int) $date->format('Y')][$day['sport']][] = $distance;

            if ($sports[$day['sport']]->hasOwnSeason()) {
                $season = Season::containing($date, $sports[$day['sport']]->getSeasonStart());
                $seasons[$season->firstYear][$day['sport']][] = $distance;
                $seasonLabels[$season->firstYear] = $season->label();
            }
        }

        krsort($years);
        krsort($seasons);
        $sports = array_intersect_key($sports, $total);
        $sportsWithSeason = array_filter($sports, static fn (Sport $sport): bool => $sport->hasOwnSeason());
        $currentSeasons = array_map(static fn (Sport $sport): Season => Season::containing($today, $sport->getSeasonStart()), $sportsWithSeason);
        $seasonNumbers = array_map($this->numbers(...), $seasons);
        $yearNumbers = array_map($this->numbers(...), $years);
        $currentSeasonNumbers = [];
        foreach ($currentSeasons as $id => $season) {
            $currentSeasonNumbers[$id] = $seasonNumbers[$season->firstYear][$id] ?? null;
        }

        return [
            'pluginId' => $installationId,
            'unit' => $units->distanceUnit(),
            'sports' => $sports,
            'sportsWithSeason' => $sportsWithSeason,
            'overview' => [
                $this->translator->trans('Total') => $this->numbers($total),
                (string) $currentYear => $yearNumbers[$currentYear] ?? [],
                ...($sportsWithSeason === [] ? [] : [
                    $this->translator->trans('Season') => array_filter($currentSeasonNumbers),
                ]),
            ],
            'currentSeasonLabels' => array_map(static fn (Season $season): string => $season->label(), $currentSeasons),
            'charts' => $this->charts($total, $units->distanceUnit()),
            'years' => $yearNumbers,
            'seasons' => $seasonNumbers,
            'seasonLabels' => $seasonLabels,
        ];
    }

    /**
     * @param array<int, list<float>> $distancesBySport
     * @return array<int, EddingtonNumber>
     */
    private function numbers(array $distancesBySport): array
    {
        return array_map(static fn (array $distances): EddingtonNumber => new EddingtonNumber($distances), $distancesBySport);
    }

    /**
     * The last bar that reaches the line of the needed days is the Eddington number.
     *
     * @param array<int, list<float>> $distancesBySport
     * @return array<int, array{id: string, width: int, height: int, specification: string, cut: bool}>
     * @throws JsonException
     */
    private function charts(array $distancesBySport, string $unit): array
    {
        $charts = [];
        foreach ($distancesBySport as $sport => $distances) {
            $number = new EddingtonNumber($distances)->value;
            $days = DaysByDistance::count($distances);
            // Short distances can have so many days that the line of the needed days would not be visible.
            $interval = max(5, (int) ceil($number * 0.3) * 5);
            $cut = $days[1] > 4 * $interval;
            $reached = [];
            $needed = [];
            foreach ($days as $distance => $count) {
                $reached[] = [$distance - 1, $count];
                $needed[] = [$distance - 1, $distance];
            }

            $chart = new ChartDefinition('eddington-chart-' . $sport, 960, 280, [
                'type' => 'category',
                'categories' => array_map(static fn (int $distance): string => $distance . ' ' . $unit, array_keys($days)),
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

            $charts[$sport] = [
                ...$chart->templateData(),
                'cut' => $cut,
            ];
        }

        return $charts;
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
