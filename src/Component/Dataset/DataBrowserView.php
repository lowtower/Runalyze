<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\DataBrowserLinker;
use App\Component\Configuration\Category\DataBrowser as BrowserConfiguration;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Date\CalendarNames;
use App\Component\Date\LocalTime;
use App\Services\Activity\SharedActivityUrlGenerator;
use DateInterval;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * @author Hannes Christiansen
 */
class DataBrowserView
{
    private const int SECONDS_PER_DAY = 86400;

    /**
     * Longest time range, about 30 years
     */
    private const int MAX_DAYS = 11000;

    /**
     * 2099-12-31 23:59:59 UTC
     */
    private const int MAX_TIMESTAMP = 4102444799;

    /**
     * Timestamp for first day to be displayed
     * @var int [timestamp without any timezone]
     */
    protected int $TimestampStart;

    /**
     * Timestamp for last day to be displayed
     * @var int [timestamp without any timezone]
     */
    protected int $TimestampEnd;

    /**
     * sportid to be displayed
     */
    protected ?int $SportId;

    /**
     * Number of days to be displayed
     */
    protected int $DayCount;

    /**
     * Days to be displayed
     * @var array<int, array{date: int, shorts: list<array<string, mixed>>, trainings: list<array<string, mixed>>}>
     */
    protected array $Days;

    /**
     * @var list<int> Sport IDs explicitly set to icon-only
     */
    protected array $SportsShort = [];

    /**
     * @var list<int> Type IDs explicitly set to icon-only
     */
    protected array $TypesShort = [];

    /**
     * @var list<int> Type IDs explicitly set to full rows
     */
    protected array $TypesNotShort = [];

    /**
     * @var array<int, array{name: string, icon: string}> distinct sports of the activities
     */
    protected array $Sports = [];

    protected DatasetConfiguration $DatasetConfig;

    /**
     * Boolean flag: has current view no activities
     */
    protected bool $AllDaysEmpty = true;

    private readonly DataBrowserLinker $navigationLinker;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        protected readonly array $query,
        private readonly TranslatorInterface $translator,
        protected AbstractDatasetQuery $DatasetQuery,
        private readonly DatasetMetadataProvider $metadata,
        private readonly BrowserConfiguration $browserConfiguration,
        private readonly WeekStart $weekStart,
        private readonly int $localNow,
        private readonly ?RunalyzeConfigurationList $configuration = null,
        private readonly ?string $athleteUrl = null,
        protected bool $isShared = false,
        private readonly bool $showPrivateActivities = false
    ) {
        $this->navigationLinker = new DataBrowserLinker($athleteUrl, $this->weekStart);
        $this->initInternalObjects();
        $this->initTimestamps();
        $this->initSports();
        $this->initDays();
    }

    protected function initInternalObjects(): void
    {
        $this->DatasetConfig = $this->DatasetQuery->getConfiguration();
        $this->DatasetQuery->setAdditionalColumns(['is_public']);

        if ($this->isShared && ! $this->showPrivateActivities) {
            $this->DatasetQuery->showOnlyPublicActivities();
        }
    }

    /**
     * Use the requested time range, or the current month or week if it is missing or invalid
     */
    protected function initTimestamps(): void
    {
        [$start, $end] = $this->requestedRange();
        $start = filter_var($start, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 0,
            ],
        ]);
        $end = filter_var($end, FILTER_VALIDATE_INT, [
            'options' => [
                'max_range' => self::MAX_TIMESTAMP,
            ],
        ]);
        $now = new LocalTime($this->localNow);

        if ($start !== false && $end !== false && $end > $start && $end - $start <= self::MAX_DAYS * self::SECONDS_PER_DAY) {
            $this->TimestampStart = $start;
            $this->TimestampEnd = $end;
        } elseif ($this->isShared || $this->browserConfiguration->showMonth()) {
            $this->TimestampStart = $now->startOfMonth()->getTimestamp();
            $this->TimestampEnd = $now->endOfMonth()->getTimestamp();
        } else {
            $this->TimestampStart = $now->startOfWeek($this->weekStart)->getTimestamp();
            $this->TimestampEnd = $now->endOfWeek($this->weekStart)->getTimestamp();
        }

        $this->DayCount = $this->dayIndex($this->TimestampEnd) + 1;
    }

    /**
     * The form for the time range sends dates in any order, all links send timestamps.
     *
     * @return array{mixed, mixed}
     */
    private function requestedRange(): array
    {
        $range = [$this->query['start'] ?? null, $this->query['end'] ?? null];
        $dates = array_filter($range, static fn (mixed $value): bool => is_string($value)
            && (DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null)?->format('Y-m-d') === $value);

        if (count($dates) !== 2) {
            return $range;
        }

        return [
            LocalTime::fromString(min($dates) . ' 00:00:00')->getTimestamp(),
            LocalTime::fromString(max($dates) . ' 23:59:59')->getTimestamp(),
        ];
    }

    private function dayIndex(int $timestamp): int
    {
        return intdiv($timestamp, self::SECONDS_PER_DAY) - intdiv($this->TimestampStart, self::SECONDS_PER_DAY);
    }

    /**
     * Init sports where activity exists.
     * #TSC
     */
    protected function initSports(): void
    {
        $sport = $this->query['sport'] ?? null;
        $this->SportId = is_numeric($sport) ? (int) $sport : null;

        foreach ($this->DatasetQuery->fetchActivitySports($this->TimestampStart, $this->TimestampEnd, $this->SportId) as $sport) {
            $this->Sports[(int) $sport['id']] = [
                'name' => (string) $sport['name'],
                'icon' => (string) $sport['img'],
            ];
        }
    }

    /**
     * Init all days for being displayed
     */
    protected function initDays(): void
    {
        $this->initShortModes();
        $this->initEmptyDays();

        foreach ($this->DatasetQuery->fetchActivities($this->TimestampStart, $this->TimestampEnd, $this->SportId) as $Training) {
            $w = $this->dayIndex((int) $Training['time']);

            if (
                in_array($Training['typeid'], $this->TypesShort)
                || (! in_array($Training['typeid'], $this->TypesNotShort) && in_array($Training['sportid'], $this->SportsShort))
            ) {
                $this->Days[$w]['shorts'][] = $Training;
            } else {
                $this->Days[$w]['trainings'][] = $Training;
            }

            $this->AllDaysEmpty = false;
        }

        if ($this->browserConfiguration->reverseMode()) {
            $this->Days = array_reverse($this->Days);
        }
    }

    /**
     * Init array with empty days
     */
    protected function initEmptyDays(): void
    {
        $this->Days = [];
        $date = new LocalTime($this->TimestampStart)->setTime(0, 0);

        for ($w = 0; $w <= ($this->DayCount - 1); $w++) {
            $this->Days[] = [
                'date' => $date->getTimestamp(),
                'shorts' => [],
                'trainings' => [],
            ];

            $date = $date->add(new DateInterval('P1D'));
        }
    }

    /**
     * Init $this->sports_short
     */
    protected function initShortModes(): void
    {
        $this->SportsShort = $this->DatasetQuery->fetchShortSportIds();
        $this->TypesShort = $this->DatasetQuery->fetchShortTypeIds(true);
        $this->TypesNotShort = $this->DatasetQuery->fetchShortTypeIds(false);
    }

    /**
     * Data for templates/dashboard/data_browser/index.html.twig
     *
     * @return array<string, mixed>
     */
    public function templateData(?SharedActivityUrlGenerator $sharedActivityUrls = null): array
    {
        $Table = new DatasetTable($this->DatasetConfig, $this->translator);
        $activity = new ActivityDetails([], $this->translator);
        $Context = new DatasetContext($activity, $this->translator, $this->metadata, sharedActivityUrls: $sharedActivityUrls, isShared: $this->isShared, configuration: $this->configuration);

        return [
            'is_shared' => $this->isShared,
            'athlete_url' => $this->athleteUrl,
            'navigation' => $this->navigation(),
            'title_links' => $this->titleLinks(),
            'sport_links' => $this->sportLinks(),
            'start' => new LocalTime($this->TimestampStart),
            'end' => new LocalTime($this->TimestampEnd),
            'sport_id' => $this->SportId,
            'year_links' => $this->yearLinks(),
            'show_labels' => $this->browserConfiguration->showLabels(),
            'show_create_links' => $this->browserConfiguration->showCreateLink() && ! $this->isShared,
            'rows' => $this->rows($Table, $Context),
            'all_days_empty' => $this->AllDaysEmpty,
            'show_active_days_only' => $this->browserConfiguration->showActiveDaysOnly(),
            'summary_rows' => $this->summaryRows($Table, $Context),
            // The columns depend on the values of all rows above.
            'columns' => $Table->columns(),
            'weather_attribution' => $Table->weatherAttribution(),
        ];
    }

    /**
     * One row for each activity and for each day without activities
     *
     * @return list<array<string, mixed>>
     */
    private function rows(DatasetTable $table, DatasetContext $context): array
    {
        $rows = [];
        $currentWeek = null;
        $currentMonth = null;

        foreach ($this->Days as $day) {
            if ($day['trainings'] === [] && $day['shorts'] === [] && $this->browserConfiguration->showActiveDaysOnly()) {
                continue;
            }

            $week = $this->weekStart->phpWeek($day['date']);
            $month = (int) gmdate('n', $day['date']);
            $firstRow = [
                'separator' => $rows === [] ? '' : $this->separator($week !== $currentWeek, $month !== $currentMonth),
                'date' => $this->dateData($day['date']),
                'short_links' => array_map(fn (array $short): array => $this->shortLink($short, $table, $context), $day['shorts']),
            ];
            $currentWeek = $week;
            $currentMonth = $month;

            if ($day['trainings'] === []) {
                $rows[] = [
                    ...$firstRow,
                    'activity' => null,
                    'cells' => [],
                ];
            }

            foreach ($day['trainings'] as $i => $training) {
                $context->setActivityData($training);

                $rows[] = [
                    ...($i === 0 ? $firstRow : [
                        'separator' => '',
                        'date' => null,
                        'short_links' => [],
                    ]),
                    'activity' => [
                        ...$this->activityLink($context),
                        'is_race' => (bool) ($training['is_race'] ?? false),
                        'is_public' => $context->activity()
                            ->isPublic(),
                    ],
                    'cells' => $table->cells($context),
                ];
            }
        }

        return $rows;
    }

    /**
     * The stronger line separates months in long time ranges and weeks in short ones.
     */
    private function separator(bool $isNewWeek, bool $isNewMonth): string
    {
        $isShortRange = $this->DayCount < 25;

        return match (true) {
            $isNewWeek && $isNewMonth => 'top-separated',
            $isNewWeek => $isShortRange ? 'top-separated' : 'top-separated-light',
            $isNewMonth => $isShortRange ? 'top-separated-light' : 'top-separated',
            default => '',
        };
    }

    /**
     * @return list<array{number: int, sport: string, cells: list<array{class: string, style: string, content: string|Markup|CellTemplate}>}>
     */
    private function summaryRows(DatasetTable $table, DatasetContext $context): array
    {
        $rows = [];

        foreach ($this->DatasetQuery->fetchSummaryForAllSport($this->TimestampStart, $this->TimestampEnd, $this->SportId) as $data) {
            $context->setActivityData($data);

            $rows[] = [
                'number' => (int) ($data['num'] ?? 0),
                'sport' => $context->metadata()
                    ->sport((int) $data['sportid'])
                    ->name,
                'cells' => $table->cells($context, [DatasetKey::Sport], isSummary: true),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $short
     * @return array{id: int|null, url: string|null, is_linked: bool, icon: Markup}
     */
    private function shortLink(array $short, DatasetTable $table, DatasetContext $context): array
    {
        $context->setActivityData($short);
        $table->includeWeatherSummarySource($context);

        return [
            ...$this->activityLink($context),
            'icon' => $table->shortLinkIcon($context),
        ];
    }

    /**
     * Private activities are not linked in the shared list.
     *
     * @return array{id: int|null, url: string|null, is_linked: bool}
     */
    private function activityLink(DatasetContext $context): array
    {
        $url = $this->isShared ? $context->publicActivityUrl() : null;

        return [
            'id' => $context->activity()
                ->id(),
            'url' => $url,
            'is_linked' => ! $this->isShared || $url !== null,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function navigation(): array
    {
        $previous = DataBrowserLinker::prevTimestamps($this->TimestampStart, $this->TimestampEnd);
        $next = DataBrowserLinker::nextTimestamps($this->TimestampStart, $this->TimestampEnd);

        return [
            'previous' => $this->navigationLinker->range($previous['start'], $previous['end'], $this->SportId),
            'next' => $this->navigationLinker->range($next['start'], $next['end'], $this->SportId),
            'today' => $this->navigationLinker->range(0, 0, $this->SportId),
            'refresh' => $this->navigationLinker->range($this->TimestampStart, $this->TimestampEnd, $this->SportId),
        ];
    }

    /**
     * @return list<array{label: string, link: array<string, mixed>}>
     */
    private function titleLinks(): array
    {
        $timestamp = ($this->TimestampStart < $this->localNow && $this->localNow < $this->TimestampEnd) ? $this->localNow : $this->TimestampStart;
        $time = new LocalTime($timestamp);

        return [
            [
                'label' => CalendarNames::month($this->translator, (int) $time->format('m')),
                'link' => $this->navigationLinker->month($timestamp, $this->SportId),
            ],
            [
                'label' => $time->format('Y'),
                'link' => $this->navigationLinker->year($timestamp, $this->SportId),
            ],
            [
                'label' => $this->weekStart->phpWeek($timestamp) . '. ' . $this->translator->trans('week'),
                'link' => $this->navigationLinker->week($timestamp, $this->SportId),
            ],
        ];
    }

    public function getDayCount(): int
    {
        return $this->DayCount;
    }

    /**
     * @return array<int, array{date: int, shorts: list<array<string, mixed>>, trainings: list<array<string, mixed>>}>
     */
    public function getDays(): array
    {
        return $this->Days;
    }

    public function getTimestampEnd(): int
    {
        return $this->TimestampEnd;
    }

    public function getTimestampStart(): int
    {
        return $this->TimestampStart;
    }

    /**
     * The link of the selected sport removes the filter.
     *
     * @return list<array{name: string, icon: string, is_selected: bool, link: array<string, mixed>}>
     */
    private function sportLinks(): array
    {
        $links = [];

        foreach ($this->Sports as $id => $sport) {
            $isSelected = $this->SportId === $id;
            $links[] = [
                'name' => $sport['name'],
                'icon' => $sport['icon'],
                'is_selected' => $isSelected,
                'link' => $this->navigationLinker->range($this->TimestampStart, $this->TimestampEnd, $isSelected ? null : $id),
            ];
        }

        return $links;
    }

    /**
     * Links to the previous 20 years, for the direct timerange selection
     * #TSC
     *
     * @return list<array{year: string, link: array<string, mixed>, is_selected: bool}>
     */
    private function yearLinks(): array
    {
        $now = new DateTimeImmutable('@' . $this->localNow);
        $oneYear = new DateInterval('P1Y');
        $selectedYear = new LocalTime($this->TimestampStart)->format('Y');

        $links = [];

        for ($i = 0; $i < 20; $i++) {
            $year = $now->format('Y');

            $links[] = [
                'year' => $year,
                'link' => $this->navigationLinker->year($now->getTimestamp(), $this->SportId),
                'is_selected' => $year === $selectedYear,
            ];

            $now = $now->sub($oneYear);
        }

        return $links;
    }

    /**
     * @return array{date: string, weekday: string, is_today: bool, is_future: bool}
     */
    private function dateData(int $timestampInNoTimezone): array
    {
        $localTime = new LocalTime($timestampInNoTimezone);

        return [
            'date' => $localTime->format('d.m.Y'),
            'weekday' => CalendarNames::shortWeekday($this->translator, (int) $localTime->format('w')),
            'is_today' => gmdate('Y-m-d', $this->localNow) === $localTime->format('Y-m-d'),
            'is_future' => $timestampInNoTimezone > $this->localNow,
        ];
    }
}
