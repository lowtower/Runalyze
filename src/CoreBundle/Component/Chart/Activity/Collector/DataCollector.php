<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Configuration;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Model\Trackdata\Loop;
use Runalyze\Parameter\Application\ActivityPlotPrecision;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 */
class DataCollector
{
    public const int X_AXIS_INDEX = 0;

    public const int X_AXIS_TIME = 1;

    public const int X_AXIS_DISTANCE = 2;

    protected string $Key;

    protected Loop $Loop;

    /**
     * Step distance in kilometers.
     */
    protected float $StepDistance;

    protected int $XAxis = 0;

    /**
     * @var array<int|string, int|float|string|null>
     */
    protected array $Data = [];

    protected ActivityPlotPrecision $Precision;

    protected bool $KnowsDistance;

    protected bool $preferTimeAxis;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        Trackdata $trackdata,
        string $key,
        protected readonly TranslatorInterface $translator,
        ?ActivityView $activityView = null
    ) {
        if (! $trackdata->has($key)) {
            throw new InvalidArgumentException('Trackdata has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->initializePreferences($activityView);
        $this->KnowsDistance = $trackdata->has(Trackdata::DISTANCE);

        $this->init($trackdata);
        $this->collect();
    }

    /**
     * @return array<int|string, int|float|string|null>
     */
    public function data(): array
    {
        return $this->Data;
    }

    public function xAxis(): int
    {
        return $this->XAxis;
    }

    protected function initializePreferences(?ActivityView $activityView): void
    {
        $this->Precision = $activityView?->getPlotPrecision() ?? Configuration::ActivityView($this->translator)->plotPrecision();
        $this->preferTimeAxis = $activityView?->usesTimeAsXAxis() ?? Configuration::ActivityView($this->translator)->usesTimeAsXAxis();
    }

    protected function init(Trackdata $trackdata): void
    {
        $this->Loop = new Loop($trackdata, $this->translator);

        $this->defineStepSize($trackdata);
        $this->defineXAxis($trackdata);
    }

    protected function collect(): void
    {
        $useCurrentValue = ($this->Key === Trackdata::DISTANCE || $this->Key === Trackdata::TIME);

        do {
            $this->move();

            $value = $useCurrentValue ? $this->Loop->current($this->Key) : $this->Loop->average($this->Key);

            if ($this->XAxis === self::X_AXIS_DISTANCE) {
                $this->Data[(string) $this->Loop->current(Trackdata::DISTANCE)] = $value;
            } elseif ($this->XAxis === self::X_AXIS_TIME) {
                $this->Data[$this->Loop->current(Trackdata::TIME) . '000'] = $value;
            } else {
                $this->Data[] = $value;
            }
        } while (! $this->Loop->isAtEnd());
    }

    /**
     * Get next step for plot data
     */
    protected function move(): void
    {
        if ($this->KnowsDistance && $this->Precision->byDistance()) {
            $this->Loop->moveDistance($this->StepDistance);
        } else {
            $this->Loop->nextStep();
        }
    }

    /**
     * Set step size
     */
    protected function defineStepSize(Trackdata $trackdata): void
    {
        if ($this->Precision->byPoints() && $trackdata->num() > $this->Precision->numberOfPoints()) {
            $this->Loop->setStepSize((int) round($trackdata->num() / $this->Precision->numberOfPoints()));
        } elseif ($this->Precision->byDistance()) {
            $this->StepDistance = $this->Precision->distanceStep() / 1000;
        }
    }

    /**
     * Define x-axis
     */
    protected function defineXAxis(Trackdata $trackdata): void
    {
        if ($this->preferTimeAxis && $trackdata->has(Trackdata::TIME) && $trackdata->totalTime() > 0) {
            $this->XAxis = self::X_AXIS_TIME;
        } elseif ($trackdata->has(Trackdata::DISTANCE) && $trackdata->totalDistance() > 0) {
            $this->XAxis = self::X_AXIS_DISTANCE;
        } elseif ($trackdata->has(Trackdata::TIME) && $trackdata->totalTime() > 0) {
            $this->XAxis = self::X_AXIS_TIME;
        } else {
            $this->XAxis = self::X_AXIS_INDEX;
        }
    }
}
