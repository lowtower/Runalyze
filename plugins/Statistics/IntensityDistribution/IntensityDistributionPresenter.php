<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\IntensityDistribution;

use App\Component\Activity\Intensity\HeartRateDistributionReader;
use App\Component\Activity\Intensity\HeartRateThresholds;
use App\Component\Activity\Intensity\IntensityDistribution;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\CalendarNames;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\SportRepository;
use App\Services\Configuration\ConfigurationManager;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class IntensityDistributionPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_IntensityDistribution';

    private const int LAST_SIX_MONTHS = 6;

    public function __construct(
        private HeartRateDistributionReader $reader,
        private StatisticsFilterFactory $filterFactory,
        private SportRepository $sportRepository,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Intensity distribution');
    }

    public function getIcon(): string
    {
        return 'layer-group';
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Your time with easy, moderate and hard intensity and the polarization index.');
    }

    public function getTemplate(): string
    {
        return '@IntensityDistribution/statistics.html.twig';
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $accountId = (int) $account->getId();
        $configuration = $this->configurationManager->getList($account);

        $latestTimes = $this->reader->findLatestTimes($accountId);
        $sports = [];
        foreach ($this->sportRepository->findAllFor($account) as $availableSport) {
            if (isset($latestTimes[(int) $availableSport->getId()])) {
                $sports[(int) $availableSport->getId()] = $availableSport;
            }
        }

        $requestedSport = filter_var($query->all()['sport'] ?? null, FILTER_VALIDATE_INT);
        $sport = $sports[(int) $requestedSport] ?? $sports[$configuration->getGeneral()->getMainSport()] ?? array_first($sports);
        $sportId = (int) $sport?->getId();

        $period = $this->filterFactory->periodFromQuery($account, $query, isset($latestTimes[$sportId]) ? (int) gmdate('Y', $latestTimes[$sportId]) : null);
        $firstThreshold = $sport?->getFirstThreshold();
        $secondThreshold = $sport?->getSecondThreshold();
        $hasThresholds = $firstThreshold !== null && $secondThreshold !== null;

        $zones = null;
        $chart = null;
        $index = null;
        if ($hasThresholds) {
            $isMondayStart = (int) $configuration->get('general.WEEK_START') === 1;
            $total = new IntensityDistribution();
            $distributions = [];
            foreach ($this->reader->find($accountId, $sportId, $period['from'], $period['until']) as $time => $histogram) {
                $distribution = IntensityDistribution::fromHistogram($histogram, $firstThreshold, $secondThreshold);
                $start = $this->intervalStart(new DateTimeImmutable('@' . $time), $period['year'], $isMondayStart)->format('Y-m-d');
                $distributions[$start] = ($distributions[$start] ?? new IntensityDistribution())->plus($distribution);
                $total = $total->plus($distribution);
            }

            if ($distributions !== [] && $total->total() > 0) {
                $index = $total->polarizationIndex();
                $zones = $this->zones($total, $firstThreshold, $secondThreshold);
                $chart = $this->chart($distributions, $period['year'], $period['from'], $period['until'], $this->filterFactory->todayFor($account), $isMondayStart);
            }
        }

        return [
            'pluginId' => $installationId,
            'sports' => array_map(static fn (Sport $sport): string => $sport->getName(), $sports),
            'sport' => $sport?->getId(),
            'year' => $period['year'],
            'years' => $period['years'],
            'yearLabel' => $period['years'][$period['year']] ?? (string) $period['year'],
            'hasThresholds' => $hasThresholds,
            'estimatedThreshold' => $sport instanceof Sport && ! $hasThresholds ? $this->reader->findEstimatedThreshold($accountId, $sportId) : null,
            'thresholdEstimate' => $hasThresholds ? null : HeartRateThresholds::estimatedFor(InternalSport::tryFrom((int) $sport?->getInternalSportId()), $configuration->getMaximalHeartRate()),
            'index' => $index === null ? null : number_format($index, 2, ',', ''),
            'polarizedAbove' => number_format(IntensityDistribution::POLARIZED_ABOVE, 2, ',', ''),
            'zones' => $zones,
            'chart' => $chart,
            'isIncomplete' => $this->reader->hasActivitiesWithoutDistribution($accountId),
        ];
    }

    /**
     * @return non-empty-list<array{label: string, color: string, time: string, limits: string, share: float}>
     */
    private function zones(IntensityDistribution $distribution, int $firstThreshold, int $secondThreshold): array
    {
        [$low, $moderate, $high] = $distribution->shares();
        $zone = static fn (string $label, ChartColor $color, int $seconds, string $limits, float $share): array => [
            'label' => $label,
            'color' => $color->value,
            'time' => sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60),
            'limits' => $limits . ' bpm',
            'share' => round(100 * $share, 1),
        ];

        return [
            $zone($this->translator->trans('Zone 1, easy'), ChartColor::Zone1, $distribution->low, '< ' . $firstThreshold, $low),
            $zone($this->translator->trans('Zone 2, moderate'), ChartColor::Zone3, $distribution->moderate, $firstThreshold . '–' . ($secondThreshold - 1), $moderate),
            $zone($this->translator->trans('Zone 3, hard'), ChartColor::Zone5, $distribution->high, '≥ ' . $secondThreshold, $high),
        ];
    }

    /**
     * @param non-empty-array<string, IntensityDistribution> $distributions by first day of the interval
     * @return array{id: string, width: int, height: int, specification: string}
     * @throws JsonException
     */
    private function chart(array $distributions, int $period, ?int $from, ?int $until, DateTimeImmutable $today, bool $isMondayStart): array
    {
        // Years end in December, all other periods end today.
        $last = $until === null ? $today : $today->setTimestamp($until - 1);
        $start = $this->intervalStart($from === null ? new DateTimeImmutable(array_key_first($distributions)) : $today->setTimestamp($from), $period, $isMondayStart);
        $step = match ($period) {
            self::LAST_SIX_MONTHS => '+1 week',
            StatisticsFilterFactory::ALL => '+1 year',
            default => '+1 month',
        };

        $categories = [];
        $hours = [[], [], []];
        for ($index = 0; $start <= $last; $start = $start->modify($step), ++$index) {
            $distribution = $distributions[$start->format('Y-m-d')] ?? new IntensityDistribution();
            $month = CalendarNames::shortMonth($this->translator, (int) $start->format('n'));
            $categories[] = match ($period) {
                self::LAST_SIX_MONTHS => $start->format('d.m.'),
                StatisticsFilterFactory::ALL => $start->format('Y'),
                12 => $month . $start->format(' y'),
                default => $month,
            };
            foreach ([$distribution->low, $distribution->moderate, $distribution->high] as $zone => $seconds) {
                $hours[$zone][] = [$index, round($seconds / 3600, 2)];
            }
        }

        $series = [];
        foreach ([
            [$this->translator->trans('Zone 1, easy'), ChartColor::Zone1],
            [$this->translator->trans('Zone 2, moderate'), ChartColor::Zone3],
            [$this->translator->trans('Zone 3, hard'), ChartColor::Zone5],
        ] as $zone => [$name, $color]) {
            $series[] = [
                'name' => $name,
                'type' => 'bar',
                'stack' => 'intensity',
                'color' => $color,
                'data' => $hours[$zone],
            ];
        }

        return new ChartDefinition('intensity-distribution', 960, 280, [
            'type' => 'category',
            'categories' => $categories,
        ], [[
            'min' => 0,
            'splitLine' => true,
            'formatter' => [
                'unit' => 'h',
            ],
        ]], $series)->templateData();
    }

    private function intervalStart(DateTimeImmutable $date, int $period, bool $isMondayStart): DateTimeImmutable
    {
        $midnight = $date->setTime(0, 0);

        return match ($period) {
            self::LAST_SIX_MONTHS => $midnight->modify(sprintf('-%d days', ((int) $date->format('w') + ($isMondayStart ? 6 : 0)) % 7)),
            StatisticsFilterFactory::ALL => $midnight->modify('first day of january this year'),
            default => $midnight->modify('first day of this month'),
        };
    }
}
