<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\ExplorerTiles;

use App\Component\Activity\Value\Distance;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\CalendarNames;
use App\Component\Map\ExplorerTiles;
use App\Component\Map\ExplorerTileSize;
use App\Component\Map\ExplorerTilesUpdater;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ExplorerTilesPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_ExplorerTiles';

    /**
     * Large tiles around the largest square that the map shows at least
     */
    private const int MINIMAL_MARGIN = 4;

    public function __construct(
        private StatisticsFilterFactory $filterFactory,
        private TrainingRepository $trainingRepository,
        private ExplorerTilesUpdater $tilesUpdater,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Explorer tiles');
    }

    public function getIcon(): string
    {
        return 'table-cells';
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('The tiles of the map that you have visited, your largest square and your largest cluster.');
    }

    public function getTemplate(): string
    {
        return '@ExplorerTiles/statistics.html.twig';
    }

    /**
     * @throws JsonException
     */
    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $installationId = StatisticsInstallation::requireId($account, $installation, self::KEY);
        $filter = $this->filterFactory->fromQuery($account, $query, defaultYear: StatisticsFilterFactory::ALL);
        $configuration = $this->configurationManager->getList($account);
        $size = ExplorerTileSize::tryFrom((int) $query->getString('size'))
            ?? ($filter['sport'] === $configuration->getGeneral()->getRunningSport() ? ExplorerTileSize::Small : ExplorerTileSize::Large);

        // All years highlight the tiles of the current year.
        $today = $this->filterFactory->todayFor($account);
        $currentYear = $today->modify('first day of january this year');
        $newSince = $filter['from'] ?? $currentYear->getTimestamp();
        $newLabel = $filter['from'] === null ? $currentYear->format('Y') : $filter['years'][$filter['year']] ?? (string) $filter['year'];

        $knownTiles = [];
        $visitedTiles = [];
        $firstVisits = [];
        foreach ($this->trainingRepository->iterateVisitedTilesFor($account, $filter['sport'] > 0 ? $filter['sport'] : null, $filter['until']) as $time => $activityTiles) {
            $interval = $this->intervalStart(new DateTimeImmutable('@' . $time), $filter['year'])->format('Y-m-d');
            foreach ($activityTiles as $smallTile) {
                $tile = $size->containing($smallTile);
                if (! isset($knownTiles[$tile]) && ! isset($visitedTiles[$tile])) {
                    $firstVisits[$interval] = ($firstVisits[$interval] ?? 0) + 1;
                }

                if ($time < $newSince) {
                    $knownTiles[$tile] = true;
                }

                if ($filter['from'] === null || $time >= $filter['from']) {
                    $visitedTiles[$tile] = true;
                }
            }
        }

        $tiles = new ExplorerTiles(array_keys($visitedTiles), $size);
        $square = $tiles->largestSquare();
        $cluster = $tiles->largestCluster();
        // Nothing stands out if all tiles are new.
        $newTiles = $knownTiles === [] ? [] : array_diff_key($visitedTiles, $knownTiles);

        return [
            'pluginId' => $installationId,
            'filter' => $filter,
            'size' => $size->value,
            'sizes' => [
                ExplorerTileSize::Large->value => $this->translator->trans('Large tiles'),
                ExplorerTileSize::Small->value => $this->translator->trans('Small tiles'),
            ],
            'count' => $tiles->count(),
            'new' => $newTiles === [] ? null : new SignedDifference(true, '+' . count($newTiles)),
            'newLabel' => $newLabel,
            'square' => $square['size'] ?? 0,
            'squareSide' => $square === null ? null : new Distance($this->translator, $tiles->sideLength($square['tile'], $square['size']), $configuration->getGeneral()->getDistanceUnitSystem()),
            'cluster' => count($cluster),
            'layers' => $square === null ? [] : $this->layers($tiles, $newTiles, array_fill_keys($cluster, true), $square, $size),
            'bounds' => $square === null ? [] : $this->mapBounds($tiles, $square, self::MINIMAL_MARGIN << ($size->value - ExplorerTileSize::Large->value)),
            'chart' => $square === null ? null : $this->chart($firstVisits, $filter['year'], $filter['from'], $filter['until'], $today),
            'layer' => $configuration->getActivityView()->getMapLayer(),
            'scroll' => $configuration->get('activity-view.TRAINING_MAP_ZOOM_ON_SCROLL') === 'true',
            'isIncomplete' => $this->tilesUpdater->hasRoutesWithoutTiles((int) $account->getId()),
        ];
    }

    /**
     * @param array<int, true> $newTiles
     * @param array<int, true> $cluster
     * @param array{tile: int, size: int} $square
     * @return list<array{id: int, segments: list<list<array{float, float}>>, routeOptions: array<string, mixed>}>
     */
    private function layers(ExplorerTiles $tiles, array $newTiles, array $cluster, array $square, ExplorerTileSize $size): array
    {
        $known = [];
        $connected = [];
        $new = [];
        foreach ($tiles->tiles() as $tile) {
            if (isset($newTiles[$tile])) {
                $new[] = $this->outline($tiles, $tile);
            } elseif (isset($cluster[$tile])) {
                $connected[] = $this->outline($tiles, $tile);
            } else {
                $known[] = $this->outline($tiles, $tile);
            }
        }

        $layers = [];
        foreach ([
            [$known, ChartColor::Zone2, 1, 0.45],
            [$connected, ChartColor::Zone4, 1, 0.5],
            [$new, ChartColor::Secondary, 1, 0.75],
            [[$this->outline($tiles, $square['tile'], $square['size'])], ChartColor::Zone5, 3, 0.0],
        ] as $index => [$segments, $color, $weight, $fillOpacity]) {
            if ($segments !== []) {
                $layers[] = [
                    'id' => $index + 1,
                    'segments' => $segments,
                    'routeOptions' => [
                        'autofit' => false,
                        'hoverable' => false,
                        'casing' => false,
                        'options' => [
                            'color' => 'var(--color-' . $color->value . ')',
                            'weight' => $weight,
                            // The borders of many small tiles would hide the map.
                            'opacity' => $size === ExplorerTileSize::Small && $fillOpacity > 0.0 ? 0.3 : 1.0,
                            'fill' => $fillOpacity > 0.0,
                            'fillOpacity' => $fillOpacity,
                        ],
                    ],
                ];
            }
        }

        return $layers;
    }

    /**
     * @param array<string, int> $firstVisits number of tiles by first day of the interval, oldest first
     * @return array{id: string, width: int, height: int, specification: string}
     * @throws JsonException
     */
    private function chart(array $firstVisits, int $period, ?int $from, ?int $until, DateTimeImmutable $today): array
    {
        $start = $this->intervalStart($from === null ? new DateTimeImmutable((string) array_key_first($firstVisits)) : $today->setTimestamp($from), $period);
        $last = $until === null ? $today : min($today, $today->setTimestamp($until - 1));
        $total = array_sum(array_filter($firstVisits, static fn (string $interval): bool => $interval < $start->format('Y-m-d'), ARRAY_FILTER_USE_KEY));

        $categories = [];
        $before = [];
        $new = [];
        for ($index = 0; $start <= $last; $start = $start->modify($period === StatisticsFilterFactory::ALL ? '+1 year' : '+1 month'), ++$index) {
            $month = CalendarNames::shortMonth($this->translator, (int) $start->format('n'));
            $categories[] = match ($period) {
                StatisticsFilterFactory::ALL => $start->format('Y'),
                12 => $month . $start->format(' y'),
                default => $month,
            };
            $visits = $firstVisits[$start->format('Y-m-d')] ?? 0;
            $before[] = [$index, $total];
            $new[] = [$index, $visits];
            $total += $visits;
        }

        $series = [];
        foreach ([
            [$this->translator->trans('Visited before'), ChartColor::Zone2, $before],
            [$this->translator->trans('New tiles'), ChartColor::Secondary, $new],
        ] as [$name, $color, $data]) {
            $series[] = [
                'name' => $name,
                'type' => 'bar',
                'stack' => 'tiles',
                'color' => $color,
                'data' => $data,
            ];
        }

        return new ChartDefinition('explorer-tiles-history', 960, 220, [
            'type' => 'category',
            'categories' => $categories,
        ], [[
            'min' => 0,
            'splitLine' => true,
        ]], $series)->templateData();
    }

    private function intervalStart(DateTimeImmutable $date, int $period): DateTimeImmutable
    {
        return $date->setTime(0, 0)->modify($period === StatisticsFilterFactory::ALL ? 'first day of january this year' : 'first day of this month');
    }

    /**
     * @return list<array{float, float}> closed line around the tiles
     */
    private function outline(ExplorerTiles $tiles, int $tile, int $size = 1): array
    {
        [$south, $west, $north, $east] = $tiles->bounds($tile, $size);

        return [[$north, $west], [$north, $east], [$south, $east], [$south, $west], [$north, $west]];
    }

    /**
     * The map starts at the largest square, because journeys would make all tiles too small.
     *
     * @param array{tile: int, size: int} $square
     * @return array{float, float, float, float} south, west, north, east [°]
     */
    private function mapBounds(ExplorerTiles $tiles, array $square, int $minimalMargin): array
    {
        [$south, $west, $north, $east] = $tiles->bounds($square['tile'], $square['size']);
        $margin = max($minimalMargin, $square['size'] / 2) / $square['size'];
        $height = $margin * ($north - $south);
        $width = $margin * ($east - $west);

        return [$south - $height, $west - $width, $north + $height, $east + $width];
    }
}
