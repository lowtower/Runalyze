<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        Trackdata $trackdata,
        array $data,
        TranslatorInterface $translator,
        protected bool $InterpolateData = true,
        ?ActivityView $activityView = null
    ) {
        if (count($data) !== $trackdata->num()) {
            throw new InvalidArgumentException('Provided data must be of same size as trackdata.');
        }

        $this->RawData = $data;

        parent::__construct($trackdata, Trackdata::DISTANCE, $translator, $activityView);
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
                $this->Data[(string) $this->Loop->current(Trackdata::DISTANCE)] = $value;
            } elseif ($this->XAxis === self::X_AXIS_TIME) {
                $this->Data[$this->Loop->current(Trackdata::TIME) . '000'] = $value;
            } else {
                $this->Data[] = $value;
            }
        } while (! $this->Loop->isAtEnd());
    }
}
