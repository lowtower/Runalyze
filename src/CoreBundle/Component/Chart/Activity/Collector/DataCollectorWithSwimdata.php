<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 */
class DataCollectorWithSwimdata extends DataCollector
{
    protected SwimSeriesLoop $LoopSwimdata;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        TrackSeries $trackdata,
        string $key,
        SwimSeries $swimdata,
        ActivityPlotSettings $activityView
    ) {
        if (! $swimdata->has($key)) {
            throw new InvalidArgumentException('Swimdata has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->initializePreferences($activityView);
        $this->KnowsDistance = $trackdata->has(TrackSeries::DISTANCE);

        $this->init($trackdata);
        $this->LoopSwimdata = new SwimSeriesLoop($swimdata);
        $this->collect();
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $value = $this->LoopSwimdata->average($this->Key);

            if ($this->XAxis === self::X_AXIS_DISTANCE) {
                $this->Data[(string) $this->Loop->current(TrackSeries::DISTANCE)] = $value;
            } elseif ($this->XAxis === self::X_AXIS_TIME) {
                $this->Data[$this->Loop->current(TrackSeries::TIME) . '000'] = $value;
            } else {
                $this->Data[] = $value;
            }
        } while (! $this->Loop->isAtEnd());
    }

    /**
     * Get next step for plot data
     */
    #[\Override]
    protected function move(): void
    {
        parent::move();

        $this->LoopSwimdata->goToIndex($this->Loop->index());
    }
}
