<?php

/**
 * This file contains class::TableZonesAbstract
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Activity\Distance;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display zones
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
abstract class TableZonesAbstract
{
    /**
     * @var int [s]
     */
    public const MINIMUM_TIME_IN_ZONE = 10;

    protected array $Data = [];

    private string $TitlePercent = ''; // #TSC

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($this->Context->trackdata()->has(Runalyze\Model\Trackdata\Entity::TIME)) {
            $this->initData();
            $this->convertData();
        }
    }

    /**
     * Get title for average
     */
    public function titleForAverage(): string
    {
        return '';
    }

    /**
     * Show average?
     */
    private function showAverage(): bool
    {
        return $this->titleForAverage() !== '';
    }

    protected function viewSettings(): ActivityViewSettings
    {
        $configuration = $this->Context->configuration();

        return $configuration instanceof RunalyzeConfigurationList
            ? new AccountActivityViewSettings($configuration)
            : new LegacyActivityViewSettings($this->translator);
    }

    abstract protected function initData(): void;

    /**
     * Get hint for footer #TSC
     */
    public function footerHint(): string
    {
        return '';
    }

    private function convertData(): void
    {
        $totalTime = 0;
        $totalDist = 0;

        foreach ($this->Data as $Info) {
            $totalTime += $Info['time'];
            $totalDist += $Info['distance'];
        }

        $distanceUnit = $this->viewSettings()->distanceUnitSystem();

        foreach ($this->Data as $i => $Info) {
            if ($totalTime > 0) {
                $percentage = round(100 * $Info['time'] / $totalTime, 1);
                $this->TitlePercent = 'Time';
            } elseif ($totalDist > 0) {
                $percentage = round(100 * $Info['distance'] / $totalDist, 1);
                $this->TitlePercent = 'Distance';
            } else {
                $percentage = '-';
            }

            $this->Data[$i]['percentage'] = $percentage;
            $this->Data[$i]['time'] = $totalTime > 0 ? Duration::format($Info['time']) : '-';
            $this->Data[$i]['distance'] = $totalDist > 0 ? new Distance($Info['distance'], $distanceUnit, $this->translator)->string() : '-';
        }
    }

    /**
     * Get template data to display the zones table
     *
     * @return array<string, mixed>|null template data, null if there are no zone data
     */
    final public function templateData(): ?array
    {
        if ($this->Data === []) {
            return null;
        }

        return [
            'template' => 'activity/training_view/table_zones.html.twig',
            'header' => $this->headerTemplateData(),
            'show_average' => $this->showAverage(),
            'rows' => $this->rowsTemplateData(),
            'footer_hint' => $this->footerHint() !== '' ? HTML::info($this->footerHint()) : '',
        ];
    }

    /**
     * Get header cells
     *
     * @return array<int, array<string, string>>
     */
    private function headerTemplateData(): array
    {
        $header = [
            [
                'content' => $this->translator->trans('Zone'),
                'style' => '',
            ],
            [
                'content' => '% ' . $this->translator->trans($this->TitlePercent),
                'style' => 'text-align: left;',
            ], // #TSC set the table column title
            [
                'content' => $this->translator->trans('Time'),
                'style' => '',
            ],
            [
                'content' => $this->translator->trans('Distance'),
                'style' => '',
            ],
        ];

        if ($this->showAverage()) {
            $header[] = [
                'content' => $this->titleForAverage(),
                'style' => '',
            ];
        }

        return $header;
    }

    /**
     * Get data rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function rowsTemplateData(): array
    {
        $rows = [];

        foreach ($this->Data as $Info) {
            $rows[] = [
                'zone' => $Info['zone'],
                'percentage' => $Info['percentage'],
                'color' => $Info['color'] ?? null, // #TSC support of colors for the percent bar
                'time' => $Info['time'],
                'distance' => $Info['distance'],
                'average' => $Info['average'],
            ];
        }

        return $rows;
    }
}
