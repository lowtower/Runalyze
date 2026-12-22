<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Service\ElevationCorrection\Strategy\StrategyCollection;
use Runalyze\Service\ElevationCorrection\Strategy\StrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;

class ElevationCorrection implements ResetInterface
{
    protected StrategyCollection $StrategyCollection;

    /**
     * @param iterable<StrategyInterface> $strategies
     */
    public function __construct(
        #[AutowireIterator('runalyze.elevation_strategy')]
        iterable $strategies
    ) {
        $this->StrategyCollection = new StrategyCollection();
        foreach ($strategies as $strategy) {
            $this->StrategyCollection->add($strategy);
        }
    }

    public function reset(): void
    {
        $this->StrategyCollection->reset();
    }

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return array<int, float|int|null>|null altitude [m]
     */
    public function loadAltitudeData(array $latitudes, array $longitudes, ?StrategyInterface $strategy = null): ?array
    {
        return $this->StrategyCollection->loadAltitudeData($latitudes, $longitudes, $strategy);
    }

    public function getLastSuccessfulStrategy(): ?StrategyInterface
    {
        return $this->StrategyCollection->getLastSuccessfulStrategy();
    }

    /**
     * @return array<string, string> strategy class name => 'not_possible'|'no_data'
     */
    public function getLastAttemptReasons(): array
    {
        return $this->StrategyCollection->getLastAttemptReasons();
    }

    /**
     * @return array<string, class-string<\Throwable>> strategy class name => exception class name
     */
    public function getLastAttemptExceptions(): array
    {
        return $this->StrategyCollection->getLastAttemptExceptions();
    }
}
