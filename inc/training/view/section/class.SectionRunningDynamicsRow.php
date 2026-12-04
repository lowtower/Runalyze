<?php

use Runalyze\Data\Cadence;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionRunningDynamicsRow extends TrainingViewSectionRowTabbedPlot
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
        $this->addCadenceAndStrideLength();
        $this->addRunningDynamics();
        $this->addNumberOfSteps();
    }

    protected function setRightContent()
    {
        if ($this->Context->trackdata()->has(Trackdata\Entity::CADENCE)) {
            if ($this->Context->activity()->sportid() === Runalyze\Configuration::General($this->translator)->runningSport()) {
                $Cadence = new Cadence\Running(translator: $this->translator);
            } else {
                $Cadence = new Cadence\General(translator: $this->translator);
            }

            $Plot = new Activity\Plot\Cadence($this->Context, $this->translator);
            $this->addRightContent('cadence', $Cadence->label(), $Plot);
        }

        if (
            $this->Context->activity()
                ->sportid() === Runalyze\Configuration::General($this->translator)->runningSport()
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::TIME)
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::DISTANCE)
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::CADENCE)
        ) {
            $this->addRightContent('stridelength', $this->translator->trans('Stride length'), new Activity\Plot\StrideLength($this->Context, $this->translator));

            if ($this->Context->trackdata()->has(Trackdata\Entity::VERTICAL_RATIO)) {
                $this->addRightContent('verticalratio', $this->translator->trans('Vertical ratio'), new Activity\Plot\VerticalRatio($this->Context, $this->translator));
            }
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::VERTICAL_OSCILLATION)) {
            $Plot = new Activity\Plot\VerticalOscillation($this->Context, $this->translator);
            $this->addRightContent('verticaloscillation', $this->translator->trans('Oscillation'), $Plot);
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::GROUNDCONTACT)) {
            $Plot = new Activity\Plot\GroundContact($this->Context, $this->translator);
            $this->addRightContent('groundcontact', $this->translator->trans('Ground contact'), $Plot);
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::GROUNDCONTACT_BALANCE)) {
            $Plot = new Activity\Plot\GroundContactBalance($this->Context, $this->translator);
            $this->addRightContent('groundcontact_balance', $this->translator->trans('Ground contact balance'), $Plot);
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
            $Oscillation = new BoxedValue(Helper::Unknown(number_format($this->Context->activity()->verticalOscillation() / 10, 1), '-'), 'cm', $this->translator->trans('Vertical oscillation'));
            $Oscillation->defineAsFloatingBlock('w50');

            $VerticalRatio = new Activity\Box\VerticalRatio($this->Context, $this->translator);
            $VerticalRatio->defineAsFloatingBlock('w50');

            $Contact = new BoxedValue(Helper::Unknown($this->Context->activity()->groundcontact(), '-'), 'ms', $this->translator->trans('Ground contact'));
            $Contact->defineAsFloatingBlock('w50');

            $GroundContactBalance = new Box\GroundContactBalance($this->Context, $this->translator);
            $GroundContactBalance->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $Oscillation;
            $this->BoxedValues[] = $VerticalRatio;
            $this->BoxedValues[] = $Contact;
            $this->BoxedValues[] = $GroundContactBalance;

            if ($this->Context->activity()->groundcontact() > 0 && $this->Context->activity()->cadence() > 0) {
                $FlightTime = new Box\FlightTime($this->Context, $this->translator);
                $FlightTime->defineAsFloatingBlock('w50');

                $FlightRatio = new Box\FlightRatio($this->Context, $this->translator);
                $FlightRatio->defineAsFloatingBlock('w50');

                $this->BoxedValues[] = $FlightTime;
                $this->BoxedValues[] = $FlightRatio;
            }
        }
    }

    protected function addNumberOfSteps()
    {
        if ($this->Context->activity()->cadence() > 0 || $this->Context->activity()->strideLength() > 0) {
            $TotalCadence = new Box\TotalCadence($this->Context, $this->translator);
            $TotalCadence->defineAsFloatingBlock('w50');

            $this->BoxedValues[] = $TotalCadence;
        }
    }
}
