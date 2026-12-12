<?php

/**
 * This file contains class::DataBrowser
 * @package Runalyze\DataBrowser
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinkRenderer;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetQuery;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Configuration;
use Runalyze\Dataset;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Factory;
use Runalyze\Parameter\Application\WeekStart;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Runalyze\Util\Time;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 * @package Runalyze\DataBrowser
 */
class DataBrowser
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
    protected $Days;

    /**
     * @var array sport ids that are explicitly set as 'only icon'
     */
    protected $SportsShort = [];

    /**
     * @var array type ids that are explicitly set as 'only icon'
     */
    protected $TypesShort = [];

    /**
     * @var array type ids that are explicitly set as 'complete row'
     */
    protected $TypesNotShort = [];

    /**
     * @var array<int, array{name: string, icon: string}> distinct sports of the activities
     */
    protected $Sports = [];

    protected DatasetConfiguration $DatasetConfig;

    protected AbstractDatasetQuery $DatasetQuery;

    protected ?Factory $Factory = null;

    /**
     * Dataset table used to render the additional columns, set by templateData()
     */
    protected ?DatasetTable $Table = null;

    protected ?DatasetContext $Context = null;

    /**
     * Number of additional columns
     */
    protected int $AdditionalColumns = 2;

    protected bool $isShared = false;

    /**
     * Boolean flag: has current view no activities
     */
    protected bool $AllDaysEmpty = true;

    private readonly DataBrowserLinker $navigationLinker;

    private readonly TranslatorInterface $translator;

    private readonly ?WeekStart $weekStart;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        protected readonly int $accountId,
        protected readonly array $query,
        ?string $athleteUrl = null,
        ?TranslatorInterface $translator = null,
        private readonly ?DatasetQuery $datasetQuery = null,
        private readonly ?RunalyzeConfigurationList $configuration = null,
        private readonly ?DatasetMetadataProvider $metadata = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->weekStart = $configuration?->getGeneral()->getWeekStart();
        $this->navigationLinker = new DataBrowserLinker($this->translator, $athleteUrl, $this->weekStart);
        $this->initInternalObjects();
        $this->initTimestamps();
        $this->initSports(); // #TSC
        $this->initDays();
    }

    protected function initInternalObjects(): void
    {
        if ($this->datasetQuery instanceof DatasetQuery) {
            $this->DatasetQuery = $this->datasetQuery;
            $this->DatasetConfig = $this->datasetQuery->getConfiguration();
        } else {
            $db = DB::getInstance();
            $this->DatasetConfig = new Dataset\Configuration($db, $this->accountId, isShared: $this->isShared, translator: $this->translator);
            $this->DatasetQuery = new Dataset\Query($this->DatasetConfig, $db, $this->accountId, $this->translator);
        }

        $this->DatasetQuery->setAdditionalColumns(['is_public']);
    }

    /**
     * Init private timestamps from request
     */
    protected function initTimestamps(): void
    {
        $start = $this->query['start'] ?? null;
        $end = $this->query['end'] ?? null;
        if (! is_numeric($start) || ! is_numeric($end)) {
            $showMonth = $this->configuration?->getDataBrowser()->showMonth() ?? Configuration::DataBrowser($this->translator)->mode()->showMonth();

            if ($showMonth) {
                $this->TimestampStart = LocalTime::fromString('first day of this month 00:00:00')->getTimestamp();
                $this->TimestampEnd = LocalTime::fromString('last day of this month 23:59:59')->getTimestamp();
            } else {
                $this->TimestampStart = new LocalTime(translator: $this->translator)->weekstart(weekStart: $this->weekStart);
                $this->TimestampEnd = new LocalTime(translator: $this->translator)->weekend(weekStart: $this->weekStart);
            }
        } else {
            $this->TimestampStart = (int) $start;
            $this->TimestampEnd = (int) $end;
        }

        $this->DayCount = (int) round(($this->TimestampEnd - $this->TimestampStart) / 86400);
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
            $this->Sports[$sport['id']] = [
                'name' => $sport['name'],
                'icon' => $sport['img'],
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
            $w = (int) Time::diffInDays($Training['time'], $this->TimestampStart);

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

        if ($this->configuration?->getDataBrowser()->reverseMode() ?? Configuration::DataBrowser($this->translator)->reverseMode()) {
            $this->Days = array_reverse($this->Days);
        }
    }

    /**
     * Init array with empty days
     */
    protected function initEmptyDays(): void
    {
        $this->Days = [];
        $date = new LocalTime($this->TimestampStart, $this->translator);
        $date->setTime(0, 0, 0);

        for ($w = 0; $w <= ($this->DayCount - 1); $w++) {
            $this->Days[] = [
                'date' => $date->getTimestamp(),
                'shorts' => [],
                'trainings' => [],
            ];

            $date->add(new \DateInterval('P1D'));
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
     * tpl/tpl.DataBrowser.php. The dataset cells are still rendered through the
     * legacy dataset table view.
     *
     * @return array<string, mixed>
     */
    public function templateData(?SharedActivityUrlGenerator $sharedActivityUrls = null): array
    {
        $showActiveDaysOnly = $this->configuration?->getDataBrowser()->showActiveDaysOnly() ?? Configuration::DataBrowser($this->translator)->showActiveDaysOnly();

        $Table = new DatasetTable($this->DatasetConfig, $this->translator);
        $activity = new ActivityEntity(translator: $this->translator);
        $Context = $this->metadata instanceof DatasetMetadataProvider
            ? new DatasetContext($activity, $this->translator, $this->metadata, sharedActivityUrls: $sharedActivityUrls, isShared: $this->isShared, configuration: $this->configuration)
            : new Dataset\Context($activity, $this->accountId, sharedActivityUrls: $sharedActivityUrls, isShared: $this->isShared, translator: $this->translator, configuration: $this->configuration);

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
            $week = $this->getWeekStart()->phpWeek($day['date'], true);
            $month = (int) LocalTime::date('n', $day['date']);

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
                'label_html' => '<small>' . $num . 'x</small> ' . $Sport->name(),
                'cells_html' => $Table->codeForColumns($Context, [Dataset\Keys::SPORT]),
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
            'show_labels' => $this->configuration?->getDataBrowser()->showLabels() ?? Configuration::DataBrowser($this->translator)->showLabels(),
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
        $now = new LocalTime(translator: $this->translator)->getTimestamp();
        $timestampForLinks = ($this->TimestampStart < $now && $now < $this->TimestampEnd) ? $now : $this->TimestampStart;
        $timeForLinks = new LocalTime($timestampForLinks, $this->translator);

        return $this->navigationLinker->monthLink(Time::month($this->translator, $timeForLinks->format('m')), $timestampForLinks, $this->SportId) . ', '
            . $this->navigationLinker->yearLink($timeForLinks->format('Y'), $timestampForLinks, $this->SportId) . ', '
            . $this->navigationLinker->weekLink($this->getWeekStart()->phpWeek($timestampForLinks, true) . '. ' . $this->translator->trans('week'), $timestampForLinks, false, $this->SportId);
    }

    private function getWeekStart(): WeekStart
    {
        return $this->weekStart ?? Configuration::General($this->translator)->weekStart();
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
        return [$this->getMonthKmLink(), $this->getWeekKmLink(), $this->getAddLink()];
    }

    public function hoverLinks(): string
    {
        return $this->getConfigLink() . $this->getRefreshLink();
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

    public function getFactory(): Factory
    {
        return $this->Factory ??= new Factory($this->accountId, $this->translator);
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
        return '<a class="window tab" href="settings/dataset">' . Icon::$CONF . '</a>';
    }

    /**
     * Get link to navigation back
     */
    protected function getPrevLink(): string
    {
        $timestamp_array = DataBrowserLinker::prevTimestamps($this->translator, $this->TimestampStart, $this->TimestampEnd);

        return $this->navigationLinker->link(Icon::$BACK, $timestamp_array['start'], $timestamp_array['end'], $this->translator->trans('back'), '', $this->SportId);
    }

    /**
     * Get link to navigation forward
     */
    protected function getNextLink(): string
    {
        $timestamp_array = DataBrowserLinker::nextTimestamps($this->translator, $this->TimestampStart, $this->TimestampEnd);

        return $this->navigationLinker->link(Icon::$NEXT, $timestamp_array['start'], $timestamp_array['end'], $this->translator->trans('next'), '', $this->SportId);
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
        $Link = $this->navigationLinker->link(Icon::$REFRESH, $this->TimestampStart, $this->TimestampEnd, '', '', $this->SportId);

        return str_replace('<a ', '<a id="' . self::REFRESH_BUTTON_ID . '" ' . TooltipRenderer::attributes($this->translator->trans('Reload current datasheet')) . ' ', $Link);
    }

    /**
     * Get link including the selection of one sport.
     * @param $active the link was clicked and is active
     */
    public function getSportLink(int $sportId, string $name, string $icon, bool $active): string
    {
        $style = 'padding-left: 2px; padding-right: 2px;';

        if ($active) {
            // if this sport is currently selected/active - the link is used for de-selection
            return $this->navigationLinker->link(
                '<i class="fa fa-fw ' . $icon . '" style="' . $style . ' color: black; font-weight:bolder; font-size: 16px; vertical-align: -2px;"></i>',
                $this->TimestampStart,
                $this->TimestampEnd,
                $name,
                ''
            );
        }

        return $this->navigationLinker->link(
            '<i class="fa fa-lg fa-fw ' . $icon . '" style="' . $style . '"></i>',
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
        return '<span id="calendar-link" class="link" title="' . $this->translator->trans('Calendar') . '">' . Icon::$CALENDAR . '</span>';
    }

    /**
     * Links to the previous 20 years, for the direct timerange selection
     * #TSC
     *
     * @return list<array{link_html: string, selected: bool}>
     */
    public function yearLinksData(): array
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $oneYear = new DateInterval('P1Y');
        $selectedYear = new LocalTime($this->TimestampStart, $this->translator)->format('Y');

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
        return '<a class="window" href="call/window.plotSumData.php?type=month" ' . TooltipRenderer::attributes($this->translator->trans('Activity per month')) . '>' . Icon::$BARS_BIG . '</a>';
    }

    /**
     * Get ajax-link for showing week-kilometer
     */
    protected function getWeekKmLink(): string
    {
        return '<a class="window" href="call/window.plotSumData.php?type=week" ' . TooltipRenderer::attributes($this->translator->trans('Activity per week')) . '>' . Icon::$BARS_SMALL . '</a>';
    }

    /**
     * Get ajax-link for searching
     */
    protected function getNaviSearchLink(): string
    {
        return '<a data-size="big" class="window" href="' . SearchLink::$WINDOW_URL . '" ' . TooltipRenderer::attributes($this->translator->trans('Search for an activity')) . '>' . Icon::$SEARCH . '</a>';
    }

    /**
     * Get ajax-link for adding a training
     */
    protected function getAddLink(): string
    {
        return '<a data-size="small" class="window" href="' . self::ADD_URL . '">' . Icon::$ADD . ' ' . $this->translator->trans('Add workout') . '</a>';
    }

    /**
     * Get ajax-link for adding a training at a given date
     */
    protected function getAddLinkForDate(int $timestampInServerTime): string
    {
        if ($timestampInServerTime > time()) {
            return '<span style="opacity:.25;">' . Icon::$ADD_SMALL . '</span>';
        }

        $date = date('d.m.Y', $timestampInServerTime);

        return '<a data-size="small" class="window" href="' . self::ADD_URL_FORM . '?date=' . $date . '">' . Icon::$ADD_SMALL . '</a>';
    }

    /**
     * Get date string for given timestamp
     * @param int $timestampInNoTimezone
     */
    public function dateString($timestampInNoTimezone): string
    {
        $localTime = new LocalTime($timestampInNoTimezone, $this->translator);
        $addLink = '';
        $weekDay = Time::weekday($this->translator, $localTime->format('w'), true);

        if (($this->configuration?->getDataBrowser()->showCreateLink() ?? Configuration::DataBrowser($this->translator)->showCreateLink()) && ! $this->isShared) {
            $addLink = $this->getAddLinkForDate($localTime->toServerTimestamp());
        }

        if ($localTime->isToday()) {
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
        return '';
    }
}
