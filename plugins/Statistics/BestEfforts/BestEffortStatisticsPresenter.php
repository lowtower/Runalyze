<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\BestEfforts;

use App\Component\Activity\BestEffort\BestEffortReader;
use App\Component\Activity\BestEffort\BestEffortType;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\SportRepository;
use App\Services\Configuration\ConfigurationManager;
use JsonException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-type Effort array{value: float, activity: int, time: int}
 */
final readonly class BestEffortStatisticsPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_BestEfforts';

    private const int NO_COMPARISON = 0;

    private const string CRITICAL_SPEED = 'critical-speed';

    /**
     * Distances of shorter durations are shown in meters or feet [s]
     */
    private const int LONG_DURATION = 300;

    public function __construct(
        private BestEffortReader $reader,
        private CriticalSpeedPresenter $criticalSpeed,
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
        return $this->translator->trans('Best efforts');
    }

    public function getIcon(): string
    {
        return 'stopwatch';
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('Your fastest pace and your highest power for distances and durations.');
    }

    public function getTemplate(): string
    {
        return '@BestEfforts/statistics.html.twig';
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $accountId = (int) $account->getId();
        $general = $this->configurationManager->getList($account)->getGeneral();

        $latestTimes = $this->reader->findLatestTimes($accountId);
        $sports = [];
        $latestYears = [];
        foreach ($this->sportRepository->findAllFor($account) as $availableSport) {
            $availableId = (int) $availableSport->getId();
            $times = array_intersect_key($latestTimes[$availableId] ?? [], array_flip(array_column($this->types($availableSport), 'value')));
            if ($times !== []) {
                $sports[$availableId] = $availableSport;
                $latestYears[$availableId] = (int) gmdate('Y', max($times));
            }
        }

        $requestedSport = filter_var($query->all()['sport'] ?? null, FILTER_VALIDATE_INT);
        $sport = $sports[(int) $requestedSport] ?? $sports[$general->getMainSport()] ?? array_first($sports);

        $period = $this->filterFactory->periodFromQuery($account, $query, $latestYears[(int) $sport?->getId()] ?? null);
        $years = $period['years'];

        // The keys of the other periods are smaller than every year.
        $isYear = $period['year'] > 12;
        $comparisons = [
            self::NO_COMPARISON => $this->translator->trans('No comparison'),
        ] + array_diff_key($years, [
            $period['year'] => true,
        ]);
        $comparison = filter_var($query->all()['vergleich'] ?? null, FILTER_VALIDATE_INT);
        if ($comparison === false || ! isset($comparisons[$comparison])) {
            $comparison = $isYear && isset($comparisons[$period['year'] - 1]) ? $period['year'] - 1 : self::NO_COMPARISON;
        }

        $yearLabel = $years[$period['year']] ?? (string) $period['year'];
        $tabs = [];
        if ($sport instanceof Sport) {
            $types = $this->types($sport);
            $sportId = (int) $sport->getId();
            $best = $this->reader->findBest($accountId, $sportId, $types, $period['from'], $period['until']);
            $compared = [];
            if ($comparison !== self::NO_COMPARISON) {
                $comparedPeriod = $this->filterFactory->periodFromQuery($account, new InputBag([
                    'jahr' => $comparison,
                ]));
                $compared = $this->reader->findBest($accountId, $sportId, $types, $comparedPeriod['from'], $comparedPeriod['until']);
            }

            foreach (array_filter($types, static fn (BestEffortType $type): bool => $type !== BestEffortType::GradeAdjusted) as $type) {
                $efforts = $best[$type->value] ?? [];
                $comparedEfforts = $compared[$type->value] ?? [];
                if ($efforts !== [] || $comparedEfforts !== []) {
                    $tabs[$type->value] = [
                        'label' => $this->tabLabel($type),
                        'chart' => $this->chart($type, $sport, array_filter([
                            $yearLabel => $efforts,
                            $comparisons[$comparison] => $comparedEfforts,
                        ])),
                        'rows' => $this->rows($type, $sport, $efforts, $comparedEfforts, $isYear ? 'd.m.' : 'd.m.y', $general->getDistanceUnitSystem()),
                        'paceUnit' => $type === BestEffortType::Power ? null : $sport->getSpeedUnit()->getAppendix(),
                        'isCompared' => $comparedEfforts !== [],
                    ];
                }
            }

            $efforts = $best[BestEffortType::GradeAdjusted->value] ?? [];
            $comparedEfforts = $compared[BestEffortType::GradeAdjusted->value] ?? [];
            $criticalSpeed = $this->criticalSpeed->figure($sport, $efforts, $comparedEfforts);
            if ($criticalSpeed !== null) {
                $tabs[self::CRITICAL_SPEED] = [
                    'label' => $this->tabLabel(BestEffortType::GradeAdjusted),
                    'figure' => $criticalSpeed,
                    'chart' => $this->criticalSpeed->chart(
                        $sport,
                        $accountId,
                        $yearLabel,
                        $isYear ? $period['year'] : null,
                        $comparison > 12 ? $comparison : null,
                        $period['from'],
                        $this->filterFactory->todayFor($account)
                    ),
                    'rows' => $this->rows(BestEffortType::Distance, $sport, $efforts, $comparedEfforts, $isYear ? 'd.m.' : 'd.m.y', $general->getDistanceUnitSystem()),
                    'paceUnit' => $sport->getSpeedUnit()->getAppendix(),
                    'isCompared' => $comparedEfforts !== [],
                ];
            }
        }

        return [
            'pluginId' => $installationId,
            'sports' => array_map(static fn (Sport $sport): string => $sport->getName(), $sports),
            'sport' => $sport?->getId(),
            'year' => $period['year'],
            'years' => $years,
            'yearLabel' => $yearLabel,
            'comparison' => $comparison,
            'comparisons' => $comparisons,
            'tabs' => $tabs,
            'isIncomplete' => $this->reader->hasActivitiesWithoutBestEfforts($accountId),
        ];
    }

    /**
     * @return list<BestEffortType>
     */
    private function types(Sport $sport): array
    {
        return match ($sport->getInternalSportId()) {
            InternalSport::Running->value => [BestEffortType::Distance, BestEffortType::Duration, BestEffortType::Power, BestEffortType::GradeAdjusted],
            InternalSport::Cycling->value => [BestEffortType::Power],
            default => [],
        };
    }

    private function tabLabel(BestEffortType $type): string
    {
        return match ($type) {
            BestEffortType::Distance => $this->translator->trans('Pace per distance'),
            BestEffortType::Duration => $this->translator->trans('Pace per duration'),
            BestEffortType::Power => $this->translator->trans('Power per duration'),
            BestEffortType::GradeAdjusted => $this->translator->trans('Critical speed'),
        };
    }

    /**
     * @param array<int, Effort> $efforts
     * @param array<int, Effort> $comparedEfforts
     * @return list<array{label: string, effort: ?array{text: string, pace: ?string, activity: int, date: string}, compared: ?array{text: string, pace: ?string, activity: int, date: string}, change: SignedDifference|string|null}>
     */
    private function rows(BestEffortType $type, Sport $sport, array $efforts, array $comparedEfforts, string $dateFormat, DistanceUnitSystem $units): array
    {
        $lengths = array_keys($efforts + $comparedEfforts);
        sort($lengths);
        $pace = PaceFormatter::forSport($sport);
        $cell = fn (int $length, ?array $effort): ?array => $effort === null ? null : [
            'text' => $this->format($type, $length, $effort['value'], $units),
            'pace' => $type === BestEffortType::Power ? null : $pace->value($this->pace($type, $length, $effort['value'])),
            'activity' => $effort['activity'],
            'date' => gmdate($dateFormat, $effort['time']),
        ];

        return array_map(fn (int $length): array => [
            'label' => $this->lengthLabel($type, $length),
            'effort' => $cell($length, $efforts[$length] ?? null),
            'compared' => $cell($length, $comparedEfforts[$length] ?? null),
            'change' => $this->change($type, $length, $efforts[$length]['value'] ?? null, $comparedEfforts[$length]['value'] ?? null, $units),
        ], $lengths);
    }

    private function change(BestEffortType $type, int $length, ?float $value, ?float $compared, DistanceUnitSystem $units): SignedDifference|string|null
    {
        if ($value === null || $compared === null) {
            return null;
        }

        // The difference has to match the rounded values next to it.
        $decimals = $this->decimals($type, $length);
        $difference = round($this->inUnit($type, $length, $value, $units) - $this->inUnit($type, $length, $compared, $units), $decimals);
        if ($difference === 0.0) {
            return '±0';
        }

        $isLonger = $difference > 0;
        $difference = abs($difference);

        return new SignedDifference(
            $isLonger !== ($type === BestEffortType::Distance),
            ($isLonger ? '+' : '−') . ($type === BestEffortType::Distance ? Duration::format($difference) : number_format($difference, $decimals, ',', '.'))
        );
    }

    private function format(BestEffortType $type, int $length, float $value, DistanceUnitSystem $units): string
    {
        $value = $this->inUnit($type, $length, $value, $units);
        if ($type === BestEffortType::Distance) {
            return Duration::format($value);
        }

        $unit = match (true) {
            $type === BestEffortType::Power => 'W',
            $length < self::LONG_DURATION => $units->elevationUnit(),
            default => $units->distanceUnit(),
        };

        return number_format($value, $this->decimals($type, $length), ',', '.') . "\u{A0}" . $unit;
    }

    /**
     * @return float rounded as it is shown
     */
    private function inUnit(BestEffortType $type, int $length, float $value, DistanceUnitSystem $units): float
    {
        if ($type === BestEffortType::Duration) {
            $value = match (true) {
                $length >= self::LONG_DURATION => $value / 1000 * $units->distanceToPreferredUnitFactor(),
                $units->isImperial() => $value / 1000 * DistanceUnitSystem::FEET_MULTIPLIER,
                default => $value,
            };
        }

        return round($value, $this->decimals($type, $length));
    }

    private function decimals(BestEffortType $type, int $length): int
    {
        return $type === BestEffortType::Duration && $length >= self::LONG_DURATION ? 2 : 0;
    }

    /**
     * @return float [s/km]
     */
    private function pace(BestEffortType $type, int $length, float $value): float
    {
        return $type === BestEffortType::Distance ? 1000 * $value / $length : 1000 * $length / $value;
    }

    private function lengthLabel(BestEffortType $type, int $length, bool $short = false): string
    {
        if ($type === BestEffortType::Distance) {
            return match (true) {
                $length === 42195 => $short ? 'M' : $this->translator->trans('Marathon'),
                $length === 21097 => $short ? 'HM' : $this->translator->trans('Half marathon'),
                $length === 1609 => $short ? '1 mi' : $this->translator->trans('1 mile'),
                $length >= 1000 => $length / 1000 . ' km',
                default => $length . ' m',
            };
        }

        return match (true) {
            $length >= 3600 => $length / 3600 . ' h',
            $length >= 60 => $length / 60 . ' min',
            default => $length . ' s',
        };
    }

    /**
     * Each length is about twice as long as the one before, so equal steps are close to a logarithmic axis.
     *
     * @param array<string, array<int, Effort>> $effortsByPeriod
     * @return array{id: string, width: int, height: int, specification: string}
     * @throws JsonException
     */
    private function chart(BestEffortType $type, Sport $sport, array $effortsByPeriod): array
    {
        $unit = $sport->getSpeedUnit();
        $isPower = $type === BestEffortType::Power;
        $isTime = ! $isPower && $unit->isTimeFormat();
        $lengths = array_keys(array_replace(...array_values($effortsByPeriod)));
        sort($lengths);

        $series = [];
        foreach ($effortsByPeriod as $label => $efforts) {
            $data = [];
            foreach ($lengths as $index => $length) {
                if (isset($efforts[$length])) {
                    $value = $efforts[$length]['value'];
                    $data[] = [$index, round($isPower ? $value : $unit->fromBaseUnit($this->pace($type, $length, $value)), 2)];
                }
            }

            $series[] = [
                'name' => (string) $label,
                'color' => $series === [] ? ChartColor::Blue : ChartColor::Zone3,
                'showPoints' => true,
                'symbolSize' => 7,
                // The selected period is drawn above the compared one.
                'z' => $series === [] ? 3 : 2,
                'data' => $data,
            ];
        }

        return new ChartDefinition('best-efforts-' . $type->value, 960, 280, [
            'type' => 'category',
            'categories' => array_map(fn (int $length): string => $this->lengthLabel($type, $length, true), $lengths),
        ], [[
            // Faster is always at the top.
            'inverse' => $isTime,
            'splitLine' => true,
            'formatter' => $isTime ? [
                'kind' => 'pace-seconds',
                'unit' => $unit->getAppendix(),
            ] : [
                'decimals' => $isPower ? 0 : 1,
                'unit' => $isPower ? 'W' : $unit->getAppendix(),
            ],
        ]], $series)->templateData();
    }
}
