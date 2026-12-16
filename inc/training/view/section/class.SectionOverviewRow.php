<?php

/**
 * This file contains class::SectionOverviewRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Box;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Overview
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionOverviewRow extends TrainingViewSectionRowFullwidth
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    /**
     * Boxed values
     * @var BoxedValue[]
     */
    protected $BoxedValues = [];

    protected function setContent()
    {
        $this->id = 'training-overview';

        $this->setBoxedValues();

        $NumberOfBoxes = count($this->BoxedValues);
        foreach ($this->BoxedValues as $Value) {
            $Value->defineAsFloatingBlockWithFixedWidth($NumberOfBoxes);
        }
    }

    /**
     * Template data of the boxed values
     *
     * @return array<int, array<string, mixed>>
     */
    protected function boxedValuesTemplateData(): array
    {
        $data = [];

        foreach ($this->BoxedValues as $Value) {
            $data[] = $Value->templateData();
        }

        return $data;
    }

    protected function setBoxedValues()
    {
        $this->BoxedValues = [
            new Box\Distance($this->Context, $this->translator),
            new BoxedValue($this->Context->dataview()->duration()->string(), '', $this->translator->trans('Time')),
            new BoxedValue($this->Context->dataview()->elapsedTime(), '', $this->translator->trans('Elapsed time')),
            new Box\Pace($this->Context, $this->translator),
            new BoxedValue(Helper::Unknown($this->Context->activity()->hrAvg(), '-'), 'bpm', $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate')),
            new BoxedValue(Helper::Unknown($this->Context->activity()->hrMax(), '-'), 'bpm', $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate')),
            new Box\Energy($this->Context),
            new BoxedValue(Helper::Unknown($this->Context->dataview()->vo2max()->value(), '-'), '', 'VO<sub>2</sub>max', $this->Context->dataview()->effectiveVO2maxIcon(), 'vo2max'),
            new Box\Trimp($this->Context, $this->translator),
            new Box\Elevation($this->Context),
        ];
    }
}
