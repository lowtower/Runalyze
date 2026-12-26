<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Component\Activity\ActivityContext;
use App\Component\Activity\ActivityContextAdapter;
use App\Repository\TrainingRepository;
use App\Services\RouteNameEvaluation\RouteNameEval;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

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
