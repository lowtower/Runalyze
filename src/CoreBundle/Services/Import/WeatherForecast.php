<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\StrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

class WeatherForecast implements ResetInterface
{
    /**
     * @var array<string, string>
     */
    private array $lastAttemptReasons = [];

    /**
     * @var array<string, Throwable>
     */
    private array $lastAttemptExceptions = [];

    /**
     * @param iterable<StrategyInterface> $strategies
     */
    public function __construct(
        #[AutowireIterator('runalyze.weather_strategy')]
        private readonly iterable $strategies,
        private readonly DatabaseCacheInterface $databaseCache
    ) {}

    public function reset(): void
    {
        $this->lastAttemptReasons = [];
        $this->lastAttemptExceptions = [];
    }

    public function loadForecast(Location $location): ?WeatherData
    {
        $this->reset();

        foreach ($this->strategies as $strategy) {
            if (! $strategy->isPossible()) {
                $this->lastAttemptReasons[$strategy::class] = 'not_possible';

                continue;
            }

            $weather = $strategy->loadForecast($location);

            if ($weather instanceof WeatherData) {
                if ($strategy->isCachable() && ! $weather->hasNoUsableData()) {
                    $this->databaseCache->cacheWeatherData($weather, $location);
                }

                return $weather;
            }

            $this->lastAttemptReasons[$strategy::class] = 'no_data';
            $exception = $strategy instanceof LastExceptionAwareInterface ? $strategy->getLastException() : null;

            if ($exception instanceof Throwable) {
                $this->lastAttemptExceptions[$strategy::class] = $exception;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> strategy class name => 'not_possible'|'no_data'
     */
    public function getLastAttemptReasons(): array
    {
        return $this->lastAttemptReasons;
    }

    /**
     * @return array<string, Throwable> strategy class name => exception
     */
    public function getLastAttemptExceptions(): array
    {
        return $this->lastAttemptExceptions;
    }
}
