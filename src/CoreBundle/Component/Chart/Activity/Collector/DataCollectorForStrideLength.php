<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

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
    public function __construct(Trackdata $trackdata, TranslatorInterface $translator, ?ActivityView $activityView = null)
    {
        parent::__construct($trackdata, Trackdata::CADENCE, $translator, $activityView);
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $avgCadence = $this->Loop->average(Trackdata::CADENCE);
            $deltaTime = $this->Loop->difference(Trackdata::TIME);
            $deltaDist = $this->Loop->difference(Trackdata::DISTANCE);

            if ($avgCadence > 0 && $deltaTime > 0) {
                $value = round($deltaDist * 1000 * 100 / ($avgCadence * 2 / 60 * $deltaTime));
            } else {
                $value = 0;
            }

            if ($this->XAxis === self::X_AXIS_DISTANCE) {
                $this->Data[(string) $this->Loop->current(Trackdata::DISTANCE)] = $value;
            } elseif ($this->XAxis === self::X_AXIS_TIME) {
                $this->Data[$this->Loop->current(Trackdata::TIME) . '000'] = $value;
            } else {
                $this->Data[] = $value;
            }
        } while (! $this->Loop->isAtEnd());
    }
}
