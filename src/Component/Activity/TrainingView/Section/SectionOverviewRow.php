<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\TrainingView\Box;
use App\Component\Activity\TrainingView\Box\BoxedValue;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Row: Overview
 *
 * @author Hannes Christiansen
 */
class SectionOverviewRow extends TrainingViewSectionRowFullwidth
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    /**
     * Boxed values
     * @var BoxedValue[]
     */
    protected array $BoxedValues = [];

    protected function setContent(): void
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

    protected function setBoxedValues(): void
    {
        $this->BoxedValues = [
            new Box\Distance($this->Context, $this->translator),
            new BoxedValue($this->Context->dataview()->duration()->string(), '', $this->translator->trans('Time')),
            new BoxedValue($this->Context->dataview()->elapsedTime(), '', $this->translator->trans('Elapsed time')),
            new Box\Pace($this->Context, $this->translator),
            new BoxedValue(BoxedValue::valueOrDash($this->Context->activity()->hrAvg()), 'bpm', $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate')),
            new BoxedValue(BoxedValue::valueOrDash($this->Context->activity()->hrMax()), 'bpm', $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate')),
            new Box\Energy($this->Context, $this->translator),
            new BoxedValue(BoxedValue::valueOrDash($this->Context->dataview()->vo2max()), '', new Markup('VO<sub>2</sub>max', 'UTF-8'), $this->Context->dataview()->effectiveVO2maxIcon(), 'vo2max'),
            new Box\Trimp($this->Context, $this->translator),
            new Box\Elevation($this->Context),
        ];
    }
}
