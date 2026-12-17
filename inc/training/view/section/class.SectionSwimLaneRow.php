<?php

declare(strict_types=1);

/**
 * This file contains class::SectionSwimLaneRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableSwimLane;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Swim lanes
 *
 * @author Hannes Christiansen & Michael Pohl
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionSwimLaneRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setRightContent(): void
    {
        $factory = new TrackMetricChartFactory($this->translator);
        $distanceUnit = $this->Context->viewSettings()->distanceUnitSystem();
        $this->addRightContent('stroke', $this->translator->trans('Stroke'), $factory->createSwimming($this->Context, Swimdata::STROKE, $distanceUnit));
        $this->addRightContent('swolf', $this->translator->trans('SWOLF'), $factory->createSwimming($this->Context, Swimdata::SWOLF, $distanceUnit));
        $this->addRightContent('swolfcycles', $this->translator->trans('SWOLFcycles'), $factory->createSwimming($this->Context, Swimdata::SWOLFCYCLES, $distanceUnit));

        // #TSC only show tab, if pool-lengh is a "part" of 100 meter
        $poollength = $this->Context->swimdata()
            ->poollength(); // in cm
        if (! empty($poollength) && 100 % ($poollength / 100) === 0) {
            $Table = new TableSwimLaneAggregateInterval($this->Context, $this->translator);
            $this->addRightContent('lanes_aggregate', $this->translator->trans('Lanes') . ' 100m', $Table->templateData());
        }
    }

    protected function setContent()
    {
        $this->withShadow = true;
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable()
    {
        $Table = new TableSwimLane($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }
}
