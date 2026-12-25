<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use DateInterval;
use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinkRenderer;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\DataBrowser as BrowserConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchLink;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Dataset\Keys;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the existing Twig data browser view for a single account.
 *
 * @author Hannes Christiansen
 */
class DataBrowserView
{
    /**
     * CSS-ID for calendar-widget
     */
    public const string CALENDAR_ID = 'data-browser-calendar';

    /**
     * CSS-ID for refresh button
     */
    public const string REFRESH_BUTTON_ID = 'refreshDataBrowser';

    /**
     * URL for the add-activity window
     */
    public const string ADD_URL = 'activity/add';

    /**
     * URL for the add-activity form window
     */
    public const string ADD_URL_FORM = 'activity/new';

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
     * Dataset table used to render the additional columns, set by templateData()
     */
    protected ?DatasetTable $Table = null;

    protected ?DatasetContext $Context = null;

    /**
     * Number of additional columns
     */
    protected int $AdditionalColumns;

    /**
     * Boolean flag: has current view no activities
     */
    protected bool $AllDaysEmpty = true;

    private readonly DataBrowserLinker $navigationLinker;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        protected readonly int $accountId,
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
        $this->AdditionalColumns = $this->isShared ? 3 : 2;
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
        $start = filter_var($this->query['start'] ?? null, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 0,
            ],
        ]);
        $end = filter_var($this->query['end'] ?? null, FILTER_VALIDATE_INT, [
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
     * Data for templates/my/data_browser.html.twig, which replaces the legacy
     * tpl/tpl.DataBrowser.php. DatasetTable renders the configured dataset cells.
     *
     * @return array<string, mixed>
     */
    public function templateData(?SharedActivityUrlGenerator $sharedActivityUrls = null): array
    {
        $showActiveDaysOnly = $this->browserConfiguration->showActiveDaysOnly();

        $Table = new DatasetTable($this->DatasetConfig, $this->translator);
        $activity = new ActivityEntity([], $this->translator);
        $Context = new DatasetContext($activity, $this->translator, $this->metadata, sharedActivityUrls: $sharedActivityUrls, isShared: $this->isShared, configuration: $this->configuration);

        $this->Table = $Table;
        $this->Context = $Context;

        if ($this->DayCount < 25) {
            $weekSeparator = ' top-separated';
            $monthSeparator = ' top-separated-light';
        } else {
            $weekSeparator = ' top-separated-light';
            $monthSeparator = ' top-separated';
        }

        $days = [];
        $currentWeek = null;
        $currentMonth = null;

        foreach ($this->Days as $i => $day) {
            $trClass = '';
            $week = $this->getWeekStart()->phpWeek($day['date']);
            $month = (int) gmdate('n', $day['date']);

            if ($i > 0 && $week != $currentWeek) {
                $trClass = $weekSeparator;
            }

            if ($i > 0 && $month != $currentMonth) {
                $trClass = ($trClass === '') ? $monthSeparator : ' top-separated';
            }

            if (! empty($day['trainings'])) {
                $shortLinksHtml = $this->shortLinksHtml($day['shorts'], $Table, $Context);

                foreach ($day['trainings'] as $t => $Training) {
                    $Context->setActivityData($Training);

                    $id = (int) $Training['id'];
                    $wkClass = (bool) ($Training['is_race'] ?? false) ? ' wk' : '';
                    $rowTrClass = ($t == 0) ? $trClass : '';
                    $onclick = $this->activityOnclick($Context);

                    $days[] = [
                        'tr_class' => $rowTrClass,
                        'row_class' => ' training' . $wkClass,
                        'row_attributes' => $onclick === '' ? '' : ' id="training_' . $id . '" ' . $onclick,
                        'show_date_cells' => ($t == 0),
                        'short_links_html' => ($t == 0) ? $shortLinksHtml : '',
                        'date_html' => $this->dateString($day['date']),
                        'additional_columns_html' => $this->codeForAdditionalColumnsForActivity(),
                        'cells_html' => $Table->codeForColumns($Context),
                        'is_empty' => false,
                        'empty_colspan' => 0,
                    ];
                }

                $currentWeek = $week;
                $currentMonth = $month;
            } elseif (! $showActiveDaysOnly || ! empty($day['shorts'])) {
                $days[] = [
                    'tr_class' => $trClass,
                    'row_class' => '',
                    'row_attributes' => '',
                    'show_date_cells' => true,
                    'short_links_html' => $this->shortLinksHtml($day['shorts'], $Table, $Context),
                    'date_html' => $this->dateString($day['date']),
                    'additional_columns_html' => '',
                    'cells_html' => '',
                    'is_empty' => true,
                    'empty_colspan' => $Table->numColumns() + $this->AdditionalColumns - 2,
                ];

                $currentWeek = $week;
                $currentMonth = $month;
            }
        }

        $summaryRows = [];

        foreach ($this->DatasetQuery->fetchSummaryForAllSport($this->TimestampStart, $this->TimestampEnd, $this->SportId) as $data) {
            $Sport = $Context->metadata()->sport((int) $data['sportid']);
            $Context->setActivityData($data);
            $num = (int) ($data['num'] ?? 0);

            $summaryRows[] = [
                'label_html' => '<small>' . $num . 'x</small> ' . htmlspecialchars($Sport->name()),
                'cells_html' => $Table->codeForColumns($Context, [Keys::SPORT]),
            ];
        }

        $sportLinks = [];

        foreach ($this->Sports as $id => $sport) {
            $sportLinks[] = $this->getSportLink((int) $id, $sport['name'], $sport['icon'], $this->SportId == $id);
        }

        return [
            'calendar_id' => self::CALENDAR_ID,
            'navigation_links' => $this->navigationLinks(),
            'title' => $this->title(),
            'icon_links' => $this->iconLinks(),
            'hover_links' => $this->hoverLinks(),
            'sport_links' => $sportLinks,
            'timestamp_start' => $this->TimestampStart,
            'timestamp_end' => $this->TimestampEnd,
            'locale_json' => $this->calendarLocaleJson(),
            'year_links' => $this->yearLinksData(),
            'show_labels' => $this->browserConfiguration->showLabels(),
            'column_labels_html' => $Table->codeForColumnLabels(),
            'additional_columns' => $this->AdditionalColumns,
            'days' => $days,
            'all_days_empty' => $this->AllDaysEmpty,
            'show_active_days_only' => $showActiveDaysOnly,
            'message_colspan' => $Table->numColumns() + $this->AdditionalColumns,
            'summary_rows' => $summaryRows,
        ];
    }

    /**
     * @param list<array<string, mixed>> $shorts
     */
    private function shortLinksHtml(array $shorts, DatasetTable $table, DatasetContext $context): string
    {
        $html = '';

        foreach ($shorts as $short) {
            $context->setActivityData($short);
            $onclick = $this->activityOnclick($context);
            $link = $table->codeForShortLink($context);
            $html .= $onclick === '' ? $link : '<span class="link" ' . $onclick . '>' . $link . '</span>';
        }

        return $html;
    }

    private function activityOnclick(DatasetContext $context): string
    {
        $id = $context->activity()->id();
        if ($id === null || $id <= 0) {
            return '';
        }

        if (! $this->isShared) {
            return ActivityLinkRenderer::attributes($id);
        }

        $url = $context->publicActivityUrl();

        return $url === null ? '' : ActivityLinkRenderer::attributes($id, $url);
    }

    private function calendarLocaleJson(): string
    {
        return (string) json_encode([
            'days' => [$this->translator->trans('Sunday'), $this->translator->trans('Monday'), $this->translator->trans('Tuesday'), $this->translator->trans('Wednesday'), $this->translator->trans('Thursday'), $this->translator->trans('Friday'), $this->translator->trans('Saturday')],
            'daysMin' => [$this->translator->trans('Su'), $this->translator->trans('Mo'), $this->translator->trans('Tu'), $this->translator->trans('We'), $this->translator->trans('Th'), $this->translator->trans('Fr'), $this->translator->trans('Sa')],
            'daysShort' => [$this->translator->trans('Sun'), $this->translator->trans('Mon'), $this->translator->trans('Tue'), $this->translator->trans('Wed'), $this->translator->trans('Thu'), $this->translator->trans('Fri'), $this->translator->trans('Sat')],
            'months' => [$this->translator->trans('January'), $this->translator->trans('February'), $this->translator->trans('March'), $this->translator->trans('April'), $this->translator->trans('May'), $this->translator->trans('June'), $this->translator->trans('July'), $this->translator->trans('August'), $this->translator->trans('September'), $this->translator->trans('October'), $this->translator->trans('November'), $this->translator->trans('December')],
            'monthsShort' => [$this->translator->trans('Jan'), $this->translator->trans('Feb'), $this->translator->trans('Mar'), $this->translator->trans('Apr'), $this->translator->trans('May'), $this->translator->trans('Jun'), $this->translator->trans('Jul'), $this->translator->trans('Aug'), $this->translator->trans('Sep'), $this->translator->trans('Oct'), $this->translator->trans('Nov'), $this->translator->trans('Dec')],
            'weekMin' => $this->translator->trans('wk'),
        ]);
    }

    /**
     * Links to navigate in calendar
     */
    public function navigationLinks(): string
    {
        // #TSC more space between for better usablility on small devices
        // #TSC use fa-lg for larger icons in the navigation (better for tablets)
        $span = '<span class="fa-lg" style="width: 25px; text-align: center; display: inline-block;">';

        return $span . $this->getCalenderLink() . '</span>'
            . $span . $this->getPrevLink() . '</span>'
            . $span . $this->getNextLink() . '</span>'
            . $span . $this->getCurrentLink() . '</span>';
    }

    /**
     * Display links to navigate in calendar
     */
    public function displayNavigationLinks(): void
    {
        echo $this->navigationLinks();
    }

    public function title(): string
    {
        $timestampForLinks = ($this->TimestampStart < $this->localNow && $this->localNow < $this->TimestampEnd) ? $this->localNow : $this->TimestampStart;
        $timeForLinks = new LocalTime($timestampForLinks);

        return $this->navigationLinker->monthLink(CalendarNames::month($this->translator, (int) $timeForLinks->format('m')), $timestampForLinks, $this->SportId) . ', '
            . $this->navigationLinker->yearLink($timeForLinks->format('Y'), $timestampForLinks, $this->SportId) . ', '
            . $this->navigationLinker->weekLink($this->getWeekStart()->phpWeek($timestampForLinks) . '. ' . $this->translator->trans('week'), $timestampForLinks, $this->SportId);
    }

    private function getWeekStart(): WeekStart
    {
        return $this->weekStart;
    }

    public function displayTitle(): void
    {
        echo $this->title();
    }

    /**
     * @return list<string>
     */
    public function iconLinks(): array
    {
        return $this->isShared
            ? [$this->getMonthKmLink(), $this->getWeekKmLink()]
            : [$this->getMonthKmLink(), $this->getWeekKmLink(), $this->getAddLink()];
    }

    public function hoverLinks(): string
    {
        return $this->isShared ? $this->getRefreshLink() : $this->getConfigLink() . $this->getRefreshLink();
    }

    public function displayHoverLinks(): void
    {
        echo $this->hoverLinks();
    }

    public function getAccountId(): int
    {
        return $this->accountId;
    }

    public function getAdditionalColumns(): int
    {
        return $this->AdditionalColumns;
    }

    public function getAllDaysEmpty(): bool
    {
        return $this->AllDaysEmpty;
    }

    public function getDatasetConfig(): DatasetConfiguration
    {
        return $this->DatasetConfig;
    }

    public function getDatasetQuery(): AbstractDatasetQuery
    {
        return $this->DatasetQuery;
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

    public function getSportId(): ?int
    {
        return $this->SportId;
    }

    /**
     * @return array<int, array{name: string, icon: string}>
     */
    public function getSports(): array
    {
        return $this->Sports;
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
     * Display config link
     */
    protected function getConfigLink(): string
    {
        return '<a class="window tab" href="settings/dataset">' . ActionIcon::CONFIGURE . '</a>';
    }

    /**
     * Get link to navigation back
     */
    protected function getPrevLink(): string
    {
        $timestamp_array = DataBrowserLinker::prevTimestamps($this->TimestampStart, $this->TimestampEnd);

        return $this->navigationLinker->link(ActionIcon::BACK, $timestamp_array['start'], $timestamp_array['end'], $this->translator->trans('back'), '', $this->SportId);
    }

    /**
     * Get link to navigation forward
     */
    protected function getNextLink(): string
    {
        $timestamp_array = DataBrowserLinker::nextTimestamps($this->TimestampStart, $this->TimestampEnd);

        return $this->navigationLinker->link(ActionIcon::NEXT, $timestamp_array['start'], $timestamp_array['end'], $this->translator->trans('next'), '', $this->SportId);
    }

    /**
     * Get link to jump to today
     */
    protected function getCurrentLink(): string
    {
        return $this->navigationLinker->link('<i class="fa fa-lg fa-fw fa-circle"></i>', 0, 0, $this->translator->trans('today'), '', $this->SportId);
    }

    /**
     * Get ajax-link for reload this DataBrowser
     */
    protected function getRefreshLink(): string
    {
        $Link = $this->navigationLinker->link(ActionIcon::REFRESH, $this->TimestampStart, $this->TimestampEnd, '', '', $this->SportId);

        return str_replace('<a ', '<a id="' . self::REFRESH_BUTTON_ID . '" ' . TooltipRenderer::attributes($this->translator->trans('Reload current datasheet')) . ' ', $Link);
    }

    /**
     * Get link including the selection of one sport.
     */
    public function getSportLink(int $sportId, string $name, string $icon, bool $active): string
    {
        $style = 'padding-left: 2px; padding-right: 2px;';

        if ($active) {
            // if this sport is currently selected/active - the link is used for de-selection
            return $this->navigationLinker->link(
                '<i class="fa fa-fw ' . htmlspecialchars($icon) . '" style="' . $style . ' color: black; font-weight:bolder; font-size: 16px; vertical-align: -2px;"></i>',
                $this->TimestampStart,
                $this->TimestampEnd,
                $name,
                ''
            );
        }

        return $this->navigationLinker->link(
            '<i class="fa fa-lg fa-fw ' . htmlspecialchars($icon) . '" style="' . $style . '"></i>',
            $this->TimestampStart,
            $this->TimestampEnd,
            $name,
            '',
            $sportId
        );
    }

    /**
     * Get ajax-link for choosing timestamps from calendar
     */
    protected function getCalenderLink(): string
    {
        if ($this->isShared) {
            return '';
        }

        return '<span id="calendar-link" class="link" title="' . $this->translator->trans('Calendar') . '">' . ActionIcon::CALENDAR . '</span>';
    }

    /**
     * Links to the previous 20 years, for the direct timerange selection
     * #TSC
     *
     * @return list<array{link_html: string, selected: bool}>
     */
    public function yearLinksData(): array
    {
        $now = new DateTimeImmutable('@' . $this->localNow);
        $oneYear = new DateInterval('P1Y');
        $selectedYear = new LocalTime($this->TimestampStart)->format('Y');

        $links = [];

        for ($i = 0; $i < 20; $i++) {
            $year = $now->format('Y');

            $links[] = [
                'link_html' => $this->navigationLinker->yearLink($year, $now->getTimestamp(), $this->SportId),
                'selected' => $year === $selectedYear,
            ];

            $now = $now->sub($oneYear);
        }

        return $links;
    }

    /**
     * Get ajax-link for showing month-kilometer
     */
    protected function getMonthKmLink(): string
    {
        if ($this->isShared) {
            return '<a class="window" href="' . $this->athleteUrl . '?type=month">' . TooltipRenderer::wrap(ActionIcon::CHART, $this->translator->trans('Activity per month')) . '</a>';
        }

        return '<a class="window" href="call/window.plotSumData.php?type=month" ' . TooltipRenderer::attributes($this->translator->trans('Activity per month')) . '>' . ActionIcon::CHART . '</a>';
    }

    /**
     * Get ajax-link for showing week-kilometer
     */
    protected function getWeekKmLink(): string
    {
        if ($this->isShared) {
            return '<a class="window" href="' . $this->athleteUrl . '?type=week">' . TooltipRenderer::wrap(ActionIcon::CHART, $this->translator->trans('Activity per week')) . '</a>';
        }

        return '<a class="window" href="call/window.plotSumData.php?type=week" ' . TooltipRenderer::attributes($this->translator->trans('Activity per week')) . '>' . ActionIcon::CHART . '</a>';
    }

    /**
     * Get ajax-link for searching
     */
    protected function getNaviSearchLink(): string
    {
        return '<a data-size="big" class="window" href="' . SearchLink::WINDOW_URL . '" ' . TooltipRenderer::attributes($this->translator->trans('Search for an activity')) . '>' . ActionIcon::SEARCH . '</a>';
    }

    /**
     * Get ajax-link for adding a training
     */
    protected function getAddLink(): string
    {
        return '<a data-size="small" class="window" href="' . self::ADD_URL . '">' . ActionIcon::ADD . ' ' . $this->translator->trans('Add workout') . '</a>';
    }

    /**
     * Get ajax-link for adding a training at a given date
     */
    protected function getAddLinkForDate(int $timestampInNoTimezone): string
    {
        if ($timestampInNoTimezone > $this->localNow) {
            return '<span style="opacity:.25;">' . ActionIcon::ADD_GREY . '</span>';
        }

        $date = gmdate('d.m.Y', $timestampInNoTimezone);

        return '<a data-size="small" class="window" href="' . self::ADD_URL_FORM . '?date=' . $date . '">' . ActionIcon::ADD_GREY . '</a>';
    }

    /**
     * Get date string for given timestamp
     */
    public function dateString(int $timestampInNoTimezone): string
    {
        $localTime = new LocalTime($timestampInNoTimezone);
        $addLink = '';
        $weekDay = CalendarNames::shortWeekday($this->translator, (int) $localTime->format('w'));

        if ($this->browserConfiguration->showCreateLink() && ! $this->isShared) {
            $addLink = $this->getAddLinkForDate($timestampInNoTimezone);
        }

        $isToday = gmdate('Y-m-d', $this->localNow) === $localTime->format('Y-m-d');
        if ($isToday) {
            $weekDay = '<strong>' . $weekDay . '</strong>';
        }

        return $localTime->format('d.m.') . ' ' . $addLink . ' ' . $weekDay;
    }

    /**
     * Additional columns that are shown next to date columns
     * The dataset table and the current context are provided as $this->Table/$this->Context by templateData().
     * @return string html string that must contain `$this->AdditionalColumns - 2` columns
     */
    public function codeForAdditionalColumnsForActivity(): string
    {
        if (! $this->isShared || ! $this->Table instanceof DatasetTable || ! $this->Context instanceof DatasetContext) {
            return '';
        }

        return $this->Table->codeForPublicIcon($this->Context);
    }
}
