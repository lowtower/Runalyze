<?php

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\SensorChartFactory;
use Runalyze\Configuration;
use Runalyze\Model\Trackdata;

class SectionRunScribeDataRow extends TrainingViewSectionRowTabbedPlot
{
    protected function setContent()
    {
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->impactGsLeft(), 1), 'G', __('Impact') . ' (' . __('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->impactGsRight(), 1), 'G', __('Impact') . ' (' . __('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->brakingGsLeft(), 1), 'G', __('Braking') . ' (' . __('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->brakingGsRight(), 1), 'G', __('Braking') . ' (' . __('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatFootstrikeType($this->Context->activity()->footstrikeTypeLeft()), '', __('Footstrike') . ' (' . __('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatFootstrikeType($this->Context->activity()->footstrikeTypeRight()), '', __('Footstrike') . ' (' . __('right') . ')');

        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->pronationExcursionLeft(), 1), '&deg;', __('Pronation excursion') . ' (' . __('left') . ')');
        $this->BoxedValues[] = new BoxedValue($this->formatNumber($this->Context->activity()->pronationExcursionRight(), 1), '&deg;', __('Pronation excursion') . ' (' . __('right') . ')');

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

        $type = $value >= 12 ? __('Fore-foot') : ($value >= 6 ? __('Mid-foot') : __('Heel'));

        return $value . ' / ' . $type;
    }

    protected function setRightContent(): void
    {
        $factory = new SensorChartFactory();
        $distanceUnit = Configuration::General()->distanceUnitSystem();
        $smooth = Configuration::ActivityView()->smoothCurves();

        if ($this->Context->trackdata()->has(Trackdata\Entity::IMPACT_GS_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::IMPACT_GS_RIGHT)) {
            $this->addRightContent('impact_gs', __('Impact Gs'), $factory->createRunScribe(
                $this->Context,
                'impact_gs',
                $distanceUnit,
                $smooth
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::BRAKING_GS_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::BRAKING_GS_RIGHT)) {
            $this->addRightContent('braking_gs', __('Braking Gs'), $factory->createRunScribe(
                $this->Context,
                'braking_gs',
                $distanceUnit,
                $smooth
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::FOOTSTRIKE_TYPE_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::FOOTSTRIKE_TYPE_RIGHT)) {
            $this->addRightContent('footstrike_type', __('Footstrike'), $factory->createRunScribe(
                $this->Context,
                'footstrike_type',
                $distanceUnit,
                $smooth
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::PRONATION_EXCURSION_LEFT) || $this->Context->trackdata()->has(Trackdata\Entity::PRONATION_EXCURSION_RIGHT)) {
            $this->addRightContent('pronation_excursion', __('Pronation excursion'), $factory->createRunScribe(
                $this->Context,
                'pronation_excursion',
                $distanceUnit,
                $smooth
            ));
        }
    }
}
