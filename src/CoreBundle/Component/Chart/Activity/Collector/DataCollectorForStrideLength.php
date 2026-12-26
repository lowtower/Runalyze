<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;

/**
 * Collect data from trackdata for stride length
 *
 * @author Hannes Christiansen
 */
class DataCollectorForStrideLength extends DataCollector
{
    /**
     * @throws InvalidArgumentException
     */
    public function __construct(TrackSeries $trackdata, ActivityPlotSettings $activityView)
    {
        parent::__construct($trackdata, TrackSeries::CADENCE, $activityView);
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $avgCadence = $this->Loop->average(TrackSeries::CADENCE);
            $deltaTime = $this->Loop->difference(TrackSeries::TIME);
            $deltaDist = $this->Loop->difference(TrackSeries::DISTANCE);

            if ($avgCadence > 0 && $deltaTime > 0) {
                $value = round($deltaDist * 1000 * 100 / ($avgCadence * 2 / 60 * $deltaTime));
            } else {
                $value = 0;
            }

            if ($this->XAxis === self::X_AXIS_DISTANCE) {
                $this->Data[(string) $this->Loop->current(TrackSeries::DISTANCE)] = $value;
            } elseif ($this->XAxis === self::X_AXIS_TIME) {
                $this->Data[$this->Loop->current(TrackSeries::TIME) . '000'] = $value;
            } else {
                $this->Data[] = $value;
            }
        } while (! $this->Loop->isAtEnd());
    }
}
