<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContextAdapter;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEval;

class ActivityContextAdapterFactory
{
    public function __construct(
        protected WeatherForecast $WeatherForecast,
        protected TrainingRepository $TrainingRepository,
        private readonly RouteNameEval $routeNameEval,
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    public function getAdapterFor(ActivityContext $context): ActivityContextAdapter
    {
        return new ActivityContextAdapter(
            $context,
            $this->WeatherForecast,
            $this->TrainingRepository,
            $this->routeNameEval,
            $this->logger
        );
    }
}
