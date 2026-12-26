<?php

declare(strict_types=1);

namespace App\Component\Chart\Activity\Collector;

use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\RouteSeriesLoop;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Configuration\ActivityPlotSettings;
use InvalidArgumentException;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 */
class DataCollectorWithRoute extends DataCollector
{
    protected RouteSeriesLoop $LoopRoute;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        TrackSeries $trackdata,
        string $key,
        RouteSeries $route,
        ActivityPlotSettings $activityView
    ) {
        if (! $route->has($key)) {
            throw new InvalidArgumentException('Route has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->initializePreferences($activityView);
        $this->KnowsDistance = $trackdata->has(TrackSeries::DISTANCE);

        $this->init($trackdata);
        $this->LoopRoute = new RouteSeriesLoop($route);
        $this->collect();
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $value = $this->LoopRoute->average($this->Key);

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

        $this->LoopRoute->goToIndex($this->Loop->index());
    }
}
