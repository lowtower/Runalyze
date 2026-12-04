<?php

declare(strict_types=1);

/**
 * This file contains class::DataCollector
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Configuration;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Swimdata\Loop;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class DataCollectorWithSwimdata extends DataCollector
{
    protected Loop $LoopSwimdata;

    private readonly TranslatorInterface $translator;

    /**
     * Construct collector
     * @throws \InvalidArgumentException
     */
    public function __construct(
        Trackdata $trackdata,
        string $key,
        Swimdata $swimdata,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if (! $swimdata->has($key)) {
            throw new \InvalidArgumentException('Swimdata has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->Precision = Configuration::ActivityView($this->translator)->plotPrecision();
        $this->KnowsDistance = $trackdata->has(Trackdata::DISTANCE);

        $this->init($trackdata);
        $this->LoopSwimdata = new Loop($swimdata, $this->translator);
        $this->collect();
    }

    /**
     * Collect data
     */
    protected function collect()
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
    protected function move()
    {
        parent::move();

        $this->LoopSwimdata->goToIndex($this->Loop->index());
    }
}
