<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use Runalyze\Configuration;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Route\Loop;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Collect data from trackdata
 *
 * @author Hannes Christiansen
 */
class DataCollectorWithRoute extends DataCollector
{
    protected Loop $LoopRoute;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        Trackdata $trackdata,
        string $key,
        Route $route,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if (! $route->has($key)) {
            throw new InvalidArgumentException('Route has no data for "' . $key . '".');
        }

        $this->Key = $key;
        $this->Precision = Configuration::ActivityView($this->translator)->plotPrecision();
        $this->KnowsDistance = $trackdata->has(Trackdata::DISTANCE);

        $this->init($trackdata);
        $this->LoopRoute = new Loop($route);
        $this->collect();
    }

    #[\Override]
    protected function collect(): void
    {
        do {
            $this->move();

            $value = $this->LoopRoute->average($this->Key);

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

        $this->LoopRoute->goToIndex($this->Loop->index());
    }
}
