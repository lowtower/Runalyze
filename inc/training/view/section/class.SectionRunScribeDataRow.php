<?php

use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionRunScribeDataRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setContent()
    {
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->impactGsLeft(), 1), 'G', $this->translator->trans('Impact') . ' (' . $this->translator->trans('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->impactGsRight(), 1), 'G', $this->translator->trans('Impact') . ' (' . $this->translator->trans('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->brakingGsLeft(), 1), 'G', $this->translator->trans('Braking') . ' (' . $this->translator->trans('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->brakingGsRight(), 1), 'G', $this->translator->trans('Braking') . ' (' . $this->translator->trans('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatFootstrikeType($this->Context->activity()->footstrikeTypeLeft()), '', $this->translator->trans('Footstrike') . ' (' . $this->translator->trans('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatFootstrikeType($this->Context->activity()->footstrikeTypeRight()), '', $this->translator->trans('Footstrike') . ' (' . $this->translator->trans('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->pronationExcursionLeft(), 1), '&deg;', $this->translator->trans('Pronation excursion') . ' (' . $this->translator->trans('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->pronationExcursionRight(), 1), '&deg;', $this->translator->trans('Pronation excursion') . ' (' . $this->translator->trans('right') . ')');

        foreach ($this->BoxedValues as $boxedValue) {
            $boxedValue->defineAsFloatingBlock('w50');
        }
    }

    /**
     * @param mixed $value
     */
    protected function formatNumber($value, int $precision = 0, string $unknown = '-'): string
    {
        if ($value === null || $value == 0) {
            return $unknown;
        }

        return number_format($value, $precision);
    }

    /**
     * @param mixed $value
     */
    protected function formatFootstrikeType($value, string $unknown = '-'): string
    {
        if ($value === null || $value == 0) {
            return $unknown;
        }

        $type = $value >= 12 ? $this->translator->trans('Fore-foot') : ($value >= 6 ? $this->translator->trans('Mid-foot') : $this->translator->trans('Heel'));

        return $value . ' / ' . $type;
    }

    protected function setRightContent()
    {
        if ($this->Context->trackdata()->has(Trackdata\Entity::IMPACT_GS_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::IMPACT_GS_RIGHT)) {
            $Plot = new Activity\Plot\ImpactGs($this->Context, $this->translator);
            $this->addRightContent('impact_gs', $this->translator->trans('Impact Gs'), $Plot);
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::BRAKING_GS_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::BRAKING_GS_RIGHT)) {
            $Plot = new Activity\Plot\BrakingGs($this->Context, $this->translator);
            $this->addRightContent('braking_gs', $this->translator->trans('Braking Gs'), $Plot);
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::FOOTSTRIKE_TYPE_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::FOOTSTRIKE_TYPE_RIGHT)) {
            $Plot = new Activity\Plot\FootstrikeType($this->Context, $this->translator);
            $this->addRightContent('footstrike_type', $this->translator->trans('Footstrike'), $Plot);
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::PRONATION_EXCURSION_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::PRONATION_EXCURSION_RIGHT)) {
            $Plot = new Activity\Plot\PronationExcursion($this->Context, $this->translator);
            $this->addRightContent('pronation_excursion', $this->translator->trans('Pronation excursion'), $Plot);
        }
    }
}
