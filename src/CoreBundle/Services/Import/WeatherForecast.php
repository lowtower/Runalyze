<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Service\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\Strategy\StrategyCollection;
use Runalyze\Service\WeatherForecast\Strategy\StrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;

class WeatherForecast implements ResetInterface
{
    protected StrategyCollection $StrategyCollection;

    /**
     * @param iterable<StrategyInterface> $strategies
     */
    public function __construct(
        #[AutowireIterator('runalyze.weather_strategy')]
        iterable $strategies,
        protected DatabaseCacheInterface $DatabaseCache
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

    public function loadForecast(Location $location): ?WeatherData
    {
        $result = $this->StrategyCollection->tryToLoadForecast($location);

        $strategy = $this->StrategyCollection->getLastSuccessfulStrategy();

        if ($result instanceof WeatherData && $strategy instanceof StrategyInterface) {
            $this->cacheWeatherData($result, $location, $strategy);
        }

        return $result;
    }

    /**
     * @return array<string, string> strategy class name => 'not_possible'|'no_data'
     */
    public function getLastAttemptReasons(): array
    {
        return $this->StrategyCollection->getLastAttemptReasons();
    }

    /**
     * @return array<string, \Throwable> strategy class name => exception
     */
    public function getLastAttemptExceptions(): array
    {
        return $this->StrategyCollection->getLastAttemptExceptions();
    }

    protected function cacheWeatherData(WeatherData $data, Location $location, StrategyInterface $strategy): void
    {
        if ($strategy->isCachable() && ! $data->hasNoUsableData()) {
            $this->DatabaseCache->cacheWeatherData($data, $location);
        }
    }
}
