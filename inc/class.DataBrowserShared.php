<?php

/**
 * This file contains class::DataBrowserShared
 * @package Runalyze\DataBrowser
 */

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shared version of DataBrowser
 * @author Hannes Christiansen
 * @package Runalyze\DataBrowser
 */
class DataBrowserShared extends DataBrowser
{
    /**
     * Number of additional columns
     */
    #[\Override]
    protected int $AdditionalColumns = 3;

    #[\Override]
    protected bool $isShared = true;

    protected bool $ShowEditLink = false;

    private readonly TranslatorInterface $translator;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        int $accountId,
        array $query,
        private readonly bool $showPrivateActivities,
        private readonly string $athleteUrl,
        ?TranslatorInterface $translator = null,
        ?DatasetQuery $datasetQuery = null,
        ?RunalyzeConfigurationList $configuration = null,
        ?DatasetMetadataProvider $metadata = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($accountId, $query, $athleteUrl, $this->translator, $datasetQuery, $configuration, $metadata);
    }

    #[\Override]
    protected function initInternalObjects(): void
    {
        parent::initInternalObjects();

        if (! $this->showPrivateActivities) {
            $this->DatasetQuery->showOnlyPublicActivities();
        }
    }

    /**
     * Init private timestamps from request
     */
    #[\Override]
    protected function initTimestamps(): void
    {
        $start = $this->query['start'] ?? null;
        $end = $this->query['end'] ?? null;
        $this->TimestampStart = is_numeric($start) ? (int) $start : LocalTime::fromString('first day of this month 00:00:00')->getTimestamp();
        $this->TimestampEnd = is_numeric($end) ? (int) $end : LocalTime::fromString('last day of this month 23:59:59')->getTimestamp();

        $this->DayCount = (int) round(($this->TimestampEnd - $this->TimestampStart) / 86400);
    }

    /**
     * Get ajax-link for choosing timestamps from calendar
     */
    protected function getCalenderLink(): string
    {
        return '';
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function iconLinks(): array
    {
        return [$this->getMonthKmLink(), $this->getWeekKmLink()];
    }

    #[\Override]
    public function hoverLinks(): string
    {
        return $this->getRefreshLink();
    }

    /**
     * Get ajax-link for showing month-kilometer
     */
    protected function getMonthKmLink(): string
    {
        return '<a class="window" href="' . $this->athleteUrl . '?type=month">' . TooltipRenderer::wrap(Icon::$BARS_BIG, $this->translator->trans('Activity per month')) . '</a>';
    }

    /**
     * Get ajax-link for showing week-kilometer
     */
    protected function getWeekKmLink(): string
    {
        return '<a class="window" href="' . $this->athleteUrl . '?type=week">' . TooltipRenderer::wrap(Icon::$BARS_SMALL, $this->translator->trans('Activity per week')) . '</a>';
    }

    /**
     * Additional columns that are shown next to date columns
     * @return string html string that must contain `$this->AdditionalColumns - 2` columns
     */
    #[\Override]
    public function codeForAdditionalColumnsForActivity(): string
    {
        if (! $this->Table instanceof DatasetTable || ! $this->Context instanceof DatasetContext) {
            return '';
        }

        return $this->Table->codeForPublicIcon($this->Context);
    }
}
