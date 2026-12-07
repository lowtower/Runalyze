<?php

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForStrideLength;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Configuration;
use Runalyze\Data\Cadence;
use Runalyze\Model\Trackdata;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;

class SectionRunningDynamicsRow extends TrainingViewSectionRowTabbedPlot
{
    protected function setContent()
    {
        $this->addCadenceAndStrideLength();
        $this->addRunningDynamics();
        $this->addNumberOfSteps();
    }

    protected function setRightContent()
    {
        $trackdata = $this->Context->trackdata();
        $activity = $this->Context->activity();
        $distanceUnit = Configuration::General()->distanceUnitSystem();
        $routeDistance = new TrackChartData()->routeDistance($this->Context);
        $factory = new TrackMetricChartFactory();

        if ($trackdata->has(Trackdata\Entity::CADENCE)) {
            if ($this->Context->activity()->sportid() === Configuration::General()->runningSport()) {
                $Cadence = new Cadence\Running();
            } else {
                $Cadence = new Cadence\General();
            }

            $this->addRightContent('cadence', $Cadence->label(), $factory->createCadence(
                $activity->id(),
                new DataCollector($trackdata, Trackdata\Entity::CADENCE),
                $Cadence,
                $activity->cadence(),
                $distanceUnit,
                $routeDistance
            ));
        }

        if (
            $this->Context->activity()
                ->sportid() === Configuration::General()->runningSport()
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::TIME)
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::DISTANCE)
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::CADENCE)
        ) {
            $this->addRightContent('stridelength', __('Stride length'), $factory->createStrideLength(
                $activity->id(),
                new DataCollectorForStrideLength($trackdata),
                $activity->strideLength(),
                $distanceUnit,
                $routeDistance
            ));

            if ($this->Context->trackdata()->has(Trackdata\Entity::VERTICAL_RATIO)) {
                $this->addRightContent('verticalratio', __('Vertical ratio'), $factory->createVerticalRatio(
                    $activity->id(),
                    new DataCollector($trackdata, Trackdata\Entity::VERTICAL_RATIO),
                    $activity->verticalRatio(),
                    $distanceUnit,
                    $routeDistance
                ));
            }
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::VERTICAL_OSCILLATION)) {
            $this->addRightContent('verticaloscillation', __('Oscillation'), $factory->createVerticalOscillation(
                $activity->id(),
                new DataCollector($trackdata, Trackdata\Entity::VERTICAL_OSCILLATION),
                $activity->verticalOscillation(),
                $distanceUnit,
                $routeDistance
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::GROUNDCONTACT)) {
            $this->addRightContent('groundcontact', __('Ground contact'), $factory->createGroundContact(
                $activity->id(),
                new DataCollector($trackdata, Trackdata\Entity::GROUNDCONTACT),
                $activity->groundcontact(),
                $distanceUnit,
                $routeDistance
            ));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::GROUNDCONTACT_BALANCE)) {
            $this->addRightContent('groundcontact_balance', __('Ground contact balance'), $factory->createGroundContactBalance(
                $activity->id(),
                new DataCollector($trackdata, Trackdata\Entity::GROUNDCONTACT_BALANCE),
                $activity->groundContactBalance(),
                $distanceUnit,
                $routeDistance
            ));
        }
    }

    protected function addCadenceAndStrideLength()
    {
        if ($this->Context->activity()->cadence() > 0 || $this->Context->activity()->strideLength() > 0) {
            $Cadence = new BoxedValue(Helper::Unknown($this->Context->dataview()->cadence()->value(), '-'), $this->Context->dataview()->cadence()->unitAsString(), $this->Context->dataview()->cadence()->label());
            $Cadence->defineAsFloatingBlock('w50');

            $StrideLength = new Activity\Box\StrideLength($this->Context);
            $StrideLength->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Cadence;
            $this->BoxedValues[] = $StrideLength;
        }
    }

    protected function addRunningDynamics()
    {
        if ($this->Context->activity()->groundcontact() > 0 || $this->Context->activity()->verticalOscillation() > 0) {
            $Oscillation = new BoxedValue(Helper::Unknown(number_format($this->Context->activity()->verticalOscillation() / 10, 1), '-'), 'cm', __('Vertical oscillation'));
            $Oscillation->defineAsFloatingBlock('w50');

            $VerticalRatio = new Activity\Box\VerticalRatio($this->Context);
            $VerticalRatio->defineAsFloatingBlock('w50');

            $Contact = new BoxedValue(Helper::Unknown($this->Context->activity()->groundcontact(), '-'), 'ms', __('Ground contact'));
            $Contact->defineAsFloatingBlock('w50');

            $GroundContactBalance = new Box\GroundContactBalance($this->Context);
            $GroundContactBalance->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Oscillation;
            $this->BoxedValues[] = $VerticalRatio;
            $this->BoxedValues[] = $Contact;
            $this->BoxedValues[] = $GroundContactBalance;

            if ($this->Context->activity()->groundcontact() > 0 && $this->Context->activity()->cadence() > 0) {
                $FlightTime = new Box\FlightTime($this->Context);
                $FlightTime->defineAsFloatingBlock('w50');

                $FlightRatio = new Box\FlightRatio($this->Context);
                $FlightRatio->defineAsFloatingBlock('w50');

                $this->BoxedValues[] = $FlightTime;
                $this->BoxedValues[] = $FlightRatio;
            }
        }
    }

    protected function addNumberOfSteps()
    {
        if ($this->Context->activity()->cadence() > 0 || $this->Context->activity()->strideLength() > 0) {
            $TotalCadence = new Box\TotalCadence($this->Context);
            $TotalCadence->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $TotalCadence;
        }
    }
}
