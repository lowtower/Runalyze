<?php

/**
 * This file contains class::TableLapsComputed
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Activity\Distance;
use Runalyze\Activity\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Configuration;
use Runalyze\Data\Laps\Laps;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Table: computed laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class TableLapsComputed extends TableLapsAbstract
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setCode()
    {
        $this->constructLaps();
    }

    protected function constructLaps()
    {
        $singleDistance = ($this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem())->distanceToKmFactor();
        $totalDistance = $this->Context->trackdata()
            ->totalDistance();

        if ($totalDistance < 2 * $singleDistance) {
            $Distances = [$singleDistance];
        } else {
            try {
                $Distances = range($singleDistance, $totalDistance, $singleDistance);
            } catch (\ValueError) {
                $Distances = [$singleDistance];
            }
        }

        $this->Laps = new Laps($this->translator, $this->Context->configuration());
        $this->Laps->calculateFrom($Distances, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null);
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $showCellForHeartrate = $this->Context->trackdata()
            ->has(Trackdata\Entity::HEARTRATE);
        $showCellForElevation = $this->Context->hasRoute() && $this->Context->route()
            ->hasElevations();

        $header = [
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Time')),
            $this->cell($this->translator->trans('Pace')),
        ];

        if ($showCellForHeartrate) {
            $header[] = $this->cell($this->translator->trans('avg.') . ' ' . $this->translator->trans('bpm'));
        }

        if ($showCellForElevation) {
            $header[] = $this->cell($this->translator->trans('elev.'));
        }

        $rows = [];
        $distanceUnit = $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem();
        $paceFormatter = new PaceFormatter($this->Context->sport()->getSpeedUnit());
        foreach ($this->Laps->objects() as $Lap) {
            $pace = $Lap->paceInSecondsPerKilometer();
            $paceValue = $pace === null ? '' : $paceFormatter->value($pace);
            $paceAppendix = $pace === null ? '' : $paceFormatter->appendix();

            $cells = [
                $this->cell($Lap->trackDistance()->string(true, Distance::$DefaultDecimalsSplitTable)),
                $this->cell($Lap->trackDuration()->string()),
                $this->cell($paceValue . '<small>' . $paceAppendix . '</small>'),
            ];

            if ($showCellForHeartrate) {
                $cells[] = $this->cell($Lap->HRavg()->inBPM() . '<small>bpm</small>');
            }

            if ($showCellForElevation) {
                $cells[] = [
                    'class' => 'c',
                    'style' => '',
                    'content' => '+' . new Elevation($Lap->elevationUp(), $distanceUnit, $this->translator)->string(false) . '/-' . new Elevation($Lap->elevationDown(), $distanceUnit, $this->translator)->string(false),
                ];
            }

            $rows[] = [
                'class' => 'r',
                'style' => '',
                'cells' => $cells,
            ];
        }

        return [
            'class' => 'fullwidth zebra-style',
            'wrapper_style' => '',
            'warning' => '',
            'header' => $header,
            'bodies' => [
                [
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string $content): array
    {
        return [
            'class' => '',
            'style' => '',
            'content' => $content,
        ];
    }
}
