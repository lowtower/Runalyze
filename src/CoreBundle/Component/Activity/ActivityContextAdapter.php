<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherDataToActivityConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Service\RouteNameEvaluation\RouteNameEval;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityContextAdapter implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected ActivityContext $Context,
        protected WeatherForecast $WeatherForecast,
        protected TrainingRepository $TrainingRepository,
        protected RouteNameEval $RouteNameEval,
        ?LoggerInterface $logger = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->logger = $logger ?? new NullLogger();
    }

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

        // #TSC set the time to the mid of the activity
        $time = new LocalTime($this->Context->getActivity()->getTime(), $this->translator);
        // we add here the elapsed time, not the duration; half this time to set the mid of the activity
        $time->add(new \DateInterval('PT' . round($this->Context->getActivity()->getElapsedTime() / 2) . 'S'));

        $location->setDateTime($time);

        if ($this->Context->hasRoute() && $this->Context->getRoute()->hasGeohashes()) {
            $this->Context->getRoute()
                ->setStartEndGeohashes();

            $location->setGeohash($this->Context->getRoute()->getStartpoint());
        }

        // #TSC set also the timezone for fetch historical time based data
        $timezone = $account->getTimezone();
        $timezoneName = Timezone::getFullNameByEnum($timezone);
        $location->setTimezone($timezoneName);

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
     * #TSC get details of the route and set it on the relevant activity fields.
     */
    public function guessRouteDetails(): bool
    {
        $activity = $this->Context->getActivity();
        if ($activity->hasRoute() && $activity->getRoute()->hasGeohashes()) {
            try {
                $result = $this->RouteNameEval->evaluate($activity->getSport(), $activity->getRoute(), $activity->getDistance());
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
