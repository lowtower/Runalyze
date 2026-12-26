<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Laps;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Symfony\Contracts\Translation\TranslatorInterface;

final class Laps
{
    /**
     * @var list<Lap>
     */
    private array $Objects = [];

    private bool $CalculateAdditionalValues = false;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ActivityViewSettings $settings
    ) {}

    public function viewSettings(): ActivityViewSettings
    {
        return $this->settings;
    }

    public function enableCalculationOfAdditionalValues(bool $flag = true): void
    {
        $this->CalculateAdditionalValues = $flag;
    }

    /**
     * @param list<float|int> $distances
     */
    public function calculateFrom(array $distances, TrackSeries $trackdata, ?RouteSeries $route = null): void
    {
        $calculator = new LapCalculator($this, $this->translator);
        $calculator->calculateAdditionalValues($this->CalculateAdditionalValues);
        $calculator->setDistances($distances);
        $calculator->calculateFrom($trackdata, $route);
    }

    /**
     * @param list<float|int> $times
     */
    public function calculateFromTimes(array $times, TrackSeries $trackdata, ?RouteSeries $route = null, ?SwimSeries $swimdata = null): void
    {
        $calculator = new LapCalculator($this, $this->translator);
        $calculator->calculateAdditionalValues($this->CalculateAdditionalValues);
        $calculator->setTimes($times);
        $calculator->calculateFrom($trackdata, $route, ($swimdata != null && $swimdata->num() > 0 ? $swimdata : null));
    }

    public function readFrom(RoundCollection $splits): void
    {
        foreach ($splits as $split) {
            $this->add(new Lap($split->getDuration(), $split->getDistance(), $this->translator, $this->settings, $split->getIntensity()));
        }
    }

    public function add(Lap $object): void
    {
        $this->Objects[] = $object;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function at(int $index): Lap
    {
        if ($index < 0 || $index >= $this->num()) {
            throw new \InvalidArgumentException('Index out of bounds.');
        }

        return $this->Objects[$index];
    }

    /**
     * @return list<Lap>
     */
    public function objects(): array
    {
        return $this->Objects;
    }

    public function num(): int
    {
        return count($this->Objects);
    }

    public function hasMoreThanActiveOrRestLaps(): bool
    {
        return array_any($this->Objects, fn (Lap $lap): bool => ! in_array($lap->getMode(), [LapIntensity::Active, LapIntensity::Rest], true));
    }
}
