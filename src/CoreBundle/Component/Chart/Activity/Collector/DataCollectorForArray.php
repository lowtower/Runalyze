<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;

class DataCollectorForArray extends DataCollector
{
    /**
     * @var array<int, int|float|null>
     */
    protected array $RawData;

    /**
     * @param array<int, int|float|null> $data
     * @throws InvalidArgumentException
     */
    public function __construct(
        TrackSeries $trackdata,
        array $data,
        ActivityPlotSettings $activityView,
        protected bool $InterpolateData = true
    ) {
        if (count($data) !== $trackdata->num()) {
            throw new InvalidArgumentException('Provided data must be of same size as trackdata.');
        }

        $this->RawData = $data;

        parent::__construct($trackdata, TrackSeries::DISTANCE, $activityView);
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            if ($this->InterpolateData) {
                $value = array_sum(
                    array_slice($this->RawData, $this->Loop->lastIndex(), $this->Loop->currentStepSize())
                ) / $this->Loop->currentStepSize();
            } else {
                $value = $this->RawData[$this->Loop->index()];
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
