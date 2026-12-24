<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use DateTime;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherDataToActivityConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEval;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Util\LocalTime;

class ActivityContextAdapter
{
    public function __construct(
        protected ActivityContext $Context,
        protected WeatherForecast $WeatherForecast,
        protected TrainingRepository $TrainingRepository,
        protected RouteNameEval $RouteNameEval,
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    /**
     * @param object $object
     */
    protected function getStrategyName($object): string
    {
        $fullClassName = $object::class;

        return substr($fullClassName, strrpos($fullClassName, '\\') + 1);
    }

    public function guessWeatherConditions(string $defaultLocationName, Account $account): void
    {
        // #TSC if not outside, no weather needed
        if (! $this->Context->getSport()->getOutside()) {
            return;
        }

        $location = new Location();
        $location->setLocationName($defaultLocationName);

        $timezone = Timezone::getFullNameByEnum($account->getTimezone());
        $location->setTimezone($timezone);
        $location->setDateTime($this->getMidpointOfActivity(new DateTimeZone($timezone)));

        $route = $this->Context->getRoute();

        if ($route instanceof Route && $route->hasGeohashes()) {
            $route->setStartEndGeohashes();
            $startpoint = $route->getStartpoint();

            if ($startpoint !== null) {
                $location->setGeohash($startpoint);
            }
        }

        // if we have no valid location-object, no forecast is meaningful
        if (! $location->isValid()) {
            return;
        }

        $weather = $this->WeatherForecast->loadForecast($location);

        if ($weather instanceof WeatherData) {
            $converter = new WeatherDataToActivityConverter();
            $converter->setActivityWeatherDataFor($this->Context->getActivity(), $weather);
        }
    }

    /**
     * Activities store their local time as if it was UTC, but weather is looked up by the actual point in time.
     */
    private function getMidpointOfActivity(DateTimeZone $accountTimezone): DateTime
    {
        $activity = $this->Context->getActivity();
        $timezoneOffset = $activity->getTimezoneOffset();

        $start = $timezoneOffset === null
            ? new DateTime(new LocalTime($activity->getTime())->format('Y-m-d H:i:s'), $accountTimezone)
            : new DateTime('@' . ($activity->getTime() - 60 * $timezoneOffset))->setTimezone($accountTimezone);

        return $start->setTimestamp($start->getTimestamp() + (int) round($activity->getElapsedTime() / 2));
    }

    /**
     * #TSC get details of the route and set it on the relevant activity fields.
     */
    public function guessRouteDetails(): bool
    {
        $activity = $this->Context->getActivity();
        $route = $activity->getRoute();

        if ($route instanceof Route && $route->hasGeohashes()) {
            try {
                $result = $this->RouteNameEval->evaluate($activity->getSport(), $route, $activity->getDistance() ?? 0.0);
            } catch (\Throwable $exception) {
                // The route name evaluation is a nice-to-have enrichment: a failing external service
                // (f.e. a throttling Overpass API) must not abort the whole activity import.
                $this->logger->warning('Route name evaluation failed.', [
                    'exception' => $exception,
                ]);

                return false;
            }

            if ($result != null) {
                // set the name not directly on route, because on Training there is also a "route(name)" attribute
                $activity->setRouteName($result->getNames());
                $activity->setNotes($result->appendNotes($activity->getNotes()));
                return true;
            }
        }

        return false;
    }

    public function isPossibleDuplicate(): bool
    {
        $activity = $this->Context->getActivity();
        $activity->getAdapter()->setActivityIdIfEmpty();

        return $this->TrainingRepository->isPossibleDuplicate($activity);
    }
}
