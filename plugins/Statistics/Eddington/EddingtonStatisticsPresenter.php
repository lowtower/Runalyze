<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use App\Component\Chart\ChartDefinition;
use App\Component\Date\CalendarNames;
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

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Your Eddington number for each sport: in total, per year and per season.');
    }

    public function getTemplate(): string
    {
        return '@Eddington/statistics.html.twig';
    }

    public function getConfigurationTemplate(): string
    {
        return '@Eddington/configuration.html.twig';
    }

    public function getConfigurationData(Account $account, Plugin $installation): array
    {
        $months = [];
        for ($month = 1; $month <= 12; ++$month) {
            $months[$month] = CalendarNames::month($this->translator, $month);
        }

        return [
            'seasonStart' => $this->firstMonthOfSeason($account, $installation),
            'months' => $months,
        ];
    }

    public function updateConfiguration(Account $account, Plugin $installation, array $data): void
    {
        StatisticsInstallation::requireId($account, $installation, self::KEY);
        $month = $this->validMonth($data['season_start'] ?? null);

        if ($month !== null) {
            $this->configurationStorage->saveValue($installation, 'season_start', (string) $month);
        }
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $firstMonth = $this->firstMonthOfSeason($account, $installation);
        $units = $this->configurationManager->getList($account)->getGeneral()->getDistanceUnitSystem();
        $today = $this->filterFactory->todayFor($account);
        $currentYear = (int) $today->format('Y');
        $currentSeason = Season::containing($today, $firstMonth);

        $sports = $this->standardDistanceSports($account);
        $total = [];
        $years = [];
        $seasons = [];
        $seasonLabels = [
            $currentSeason->firstYear => $currentSeason->label(),
        ];
        foreach ($this->trainingRepository->findDailyDistancesFor($account, array_keys($sports)) as $day) {
            $date = new DateTimeImmutable('@' . $day['dayStart']);
            $season = Season::containing($date, $firstMonth);
            // Distances are stored in steps of 10 m, so 10 miles are stored as 16.09 km, which is 9.998 miles.
            $distance = round($day['distance'] * $units->distanceToPreferredUnitFactor(), 2);

            $total[$day['sport']][] = $distance;
            $years[(int) $date->format('Y')][$day['sport']][] = $distance;
            $seasons[$season->firstYear][$day['sport']][] = $distance;
            $seasonLabels[$season->firstYear] = $season->label();
        }

        krsort($years);
        krsort($seasons);

        return [
            'pluginId' => $installation->getId(),
            'unit' => $units->distanceUnit(),
            'sports' => array_intersect_key($sports, $total),
            'overview' => [
                $this->translator->trans('Total') => $this->numbers($total),
                (string) $currentYear => $this->numbers($years[$currentYear] ?? []),
                ...($firstMonth === 1 ? [] : [
                    $currentSeason->label() => $this->numbers($seasons[$currentSeason->firstYear] ?? []),
                ]),
            ],
            'charts' => $this->charts($total, $units->distanceUnit()),
            'years' => array_map($this->numbers(...), $years),
            'seasons' => $firstMonth === 1 ? [] : array_map($this->numbers(...), $seasons),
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
     * The curve of the days crosses the diagonal at the Eddington number.
     *
     * @param array<int, list<float>> $distancesBySport
     * @return array<int, array{id: string, width: int, height: int, specification: string}>
     * @throws JsonException
     */
    private function charts(array $distancesBySport, string $unit): array
    {
        $charts = [];
        foreach ($distancesBySport as $sport => $distances) {
            $number = new EddingtonNumber($distances)->value;
            $interval = intdiv($number, 2) + 1;
            $interval = $interval > 5 ? (int) ceil($interval / 5) * 5 : $interval;
            $reached = [];
            $needed = [];
            foreach (DaysByDistance::count($distances) as $distance => $days) {
                $reached[] = [$distance, $days];
                $needed[] = [$distance, $distance];
            }

            $charts[$sport] = new ChartDefinition('eddington-chart-' . $sport, 480, 260, [
                'min' => 0,
                'minInterval' => 1,
                'axisLine' => true,
                'splitLine' => true,
                'tooltipLabel' => $this->translator->trans('Distance'),
                'formatter' => [
                    'decimals' => 0,
                    'unit' => $unit,
                ],
            ], [[
                'min' => 0,
                // Short distances can have so many days that the crossing would not be visible.
                'max' => 4 * $interval,
                'interval' => $interval,
                'axisLine' => true,
                'splitLine' => true,
            ]], [
                [
                    'name' => $this->translator->trans('Days reached'),
                    'color' => '#C61D17',
                    // The step down after the number is at the number itself, so it always meets the diagonal there.
                    'step' => 'start',
                    'data' => $reached,
                    'annotations' => $number === 0 ? [] : [[
                        'x' => $number,
                        'y' => $number,
                        'text' => (string) $number,
                    ]],
                ],
                [
                    'name' => $this->translator->trans('Days needed'),
                    'color' => '#666666',
                    'data' => $needed,
                ],
            ])->templateData();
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

    private function firstMonthOfSeason(Account $account, Plugin $installation): int
    {
        $id = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $values = $this->configurationStorage->loadForPlugins([$id])[$id] ?? [];

        return $this->validMonth($values['season_start'] ?? null) ?? Season::DEFAULT_FIRST_MONTH;
    }

    private function validMonth(mixed $month): ?int
    {
        return filter_var($month, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 1,
                'max_range' => 12,
            ],
            'flags' => FILTER_NULL_ON_FAILURE,
        ]);
    }
}
