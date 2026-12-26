<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\StrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

class ElevationCorrection implements ResetInterface
{
    private ?StrategyInterface $lastSuccessfulStrategy = null;

    /**
     * @var array<string, string>
     */
    private array $lastAttemptReasons = [];

    /**
     * @var array<string, class-string<Throwable>>
     */
    private array $lastAttemptExceptions = [];

    /**
     * @param iterable<StrategyInterface> $strategies
     */
    public function __construct(
        #[AutowireIterator('runalyze.elevation_strategy')]
        private readonly iterable $strategies
    ) {}

    public function reset(): void
    {
        $this->lastSuccessfulStrategy = null;
        $this->lastAttemptReasons = [];
        $this->lastAttemptExceptions = [];
    }

    /**
     * An explicitly selected strategy is used without checking whether it is possible and without fallback.
     *
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return array<int, float|int|null>|null altitude [m]
     *
     * @throws InvalidArgumentException if the coordinates are incomplete
     */
    public function loadAltitudeData(array $latitudes, array $longitudes, ?StrategyInterface $selected = null): ?array
    {
        $this->reset();

        if ($selected instanceof StrategyInterface) {
            return $this->loadFrom($selected, $latitudes, $longitudes);
        }

        if ($latitudes === []) {
            return null;
        }

        if (count($latitudes) !== count($longitudes)) {
            throw new InvalidArgumentException('Latitudes and longitudes must be of same size.');
        }

        foreach ($this->strategies as $strategy) {
            if (! $strategy->isPossible()) {
                $this->lastAttemptReasons[$strategy::class] = 'not_possible';

                continue;
            }

            $altitudes = $this->loadFrom($strategy, $latitudes, $longitudes);

            if ($altitudes !== null) {
                return $altitudes;
            }

            $this->lastAttemptReasons[$strategy::class] = 'no_data';
            $exception = $strategy instanceof LastExceptionAwareInterface ? $strategy->getLastException() : null;

            if ($exception instanceof Throwable) {
                $this->lastAttemptExceptions[$strategy::class] = $exception::class;
            }
        }

        return null;
    }

    public function getLastSuccessfulStrategy(): ?StrategyInterface
    {
        return $this->lastSuccessfulStrategy;
    }

    /**
     * @return array<string, string> strategy class name => 'not_possible'|'no_data'
     */
    public function getLastAttemptReasons(): array
    {
        return $this->lastAttemptReasons;
    }

    /**
     * @return array<string, class-string<Throwable>> strategy class name => exception class name
     */
    public function getLastAttemptExceptions(): array
    {
        return $this->lastAttemptExceptions;
    }

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return array<int, int|null>|null altitude [m]
     */
    private function loadFrom(StrategyInterface $strategy, array $latitudes, array $longitudes): ?array
    {
        $altitudes = $strategy->loadAltitudeData($latitudes, $longitudes);

        if ($altitudes !== null) {
            $this->lastSuccessfulStrategy = $strategy;
        }

        return $altitudes;
    }
}
