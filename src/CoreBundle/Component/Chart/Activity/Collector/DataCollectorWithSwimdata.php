<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Swimdata\Loop;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 */
class DataCollectorWithSwimdata extends DataCollector
{
    protected Loop $LoopSwimdata;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        Trackdata $trackdata,
        string $key,
        Swimdata $swimdata,
        TranslatorInterface $translator,
        ?ActivityView $activityView = null
    ) {
        $this->translator = $translator;
        if (! $swimdata->has($key)) {
            throw new InvalidArgumentException('Swimdata has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->initializePreferences($activityView);
        $this->KnowsDistance = $trackdata->has(Trackdata::DISTANCE);

        $this->init($trackdata);
        $this->LoopSwimdata = new Loop($swimdata, $this->translator);
        $this->collect();
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $value = $this->LoopSwimdata->average($this->Key);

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
    #[\Override]
    protected function move(): void
    {
        parent::move();

        $this->LoopSwimdata->goToIndex($this->Loop->index());
    }
}
