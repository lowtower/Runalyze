<?php

declare(strict_types=1);

/**
 * This file contains class::Laps
 * @package Runalyze\Data\Laps
 */

namespace Runalyze\Data\Laps;

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Model\Activity\Splits;
use Runalyze\Model\Route;
use Runalyze\Model\Swimdata;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Object of laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\Data\Laps
 */
class Laps
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null,
        private readonly ?RunalyzeConfigurationList $configuration = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function configuration(): ?RunalyzeConfigurationList
    {
        return $this->configuration;
    }

    /**
     * @var \Runalyze\Data\Laps\Lap[]
     */
    protected array $Objects;

    protected bool $CalculateAdditionalValues = false;

    public function enableCalculationOfAdditionalValues(bool $flag = true): void
    {
        $this->CalculateAdditionalValues = $flag;
    }

    public function calculateFrom(array $distances, Trackdata\Entity $trackdata, ?Route\Entity $route = null): void
    {
        $Calculator = new Calculator($this, $this->translator);
        $Calculator->calculateAdditionalValues($this->CalculateAdditionalValues);
        $Calculator->setDistances($distances);
        $Calculator->calculateFrom($trackdata, $route);
    }

    public function calculateFromTimes(array $times, Trackdata\Entity $trackdata, ?Route\Entity $route = null, ?Swimdata\Entity $swimdata = null): void
    {
        $Calculator = new Calculator($this, $this->translator);
        $Calculator->calculateAdditionalValues($this->CalculateAdditionalValues);
        $Calculator->setTimes($times);
        $Calculator->calculateFrom($trackdata, $route, ($swimdata != null && $swimdata->num() > 0 ? $swimdata : null));
    }

    public function readFrom(Splits\Entity $splits): void
    {
        $SplitsReader = new SplitsReader($this, $this->translator);
        $SplitsReader->readFrom($splits);
    }

    public function add(Lap $object): void
    {
        $this->Objects[] = $object;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function at(int $index): \Runalyze\Data\Laps\Lap
    {
        if ($index < 0 || $index > $this->num()) {
            throw new \InvalidArgumentException('Index out of bounds.');
        }

        return $this->Objects[$index];
    }

    /**
     * @return \Runalyze\Data\Laps\Lap[]
     */
    public function objects(): array
    {
        return $this->Objects;
    }

    public function num(): int
    {
        return count($this->Objects);
    }

    /**
     * true if there other laps with mode not ACTIVE and not RESTING.
     * #TSC
     */
    public function hasMoreThanActiveOrRestLaps(): bool
    {
        return array_any($this->Objects, fn (\Runalyze\Data\Laps\Lap $lap): bool => ! $lap->getMode()->isActive() && ! $lap->getMode()->isRest());
    }
}
