<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContextAdapter;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Service\RouteNameEvaluation\RouteNameEval;
use Runalyze\Service\RouteNameEvaluation\RouteNameEvalFactory;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityContextAdapterFactory
{
    protected RouteNameEval $RouteNameEval;

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected WeatherForecast $WeatherForecast,
        protected TrainingRepository $TrainingRepository,
        RouteNameEvalFactory $routeNameEvalFactory,
        protected ?LoggerInterface $logger = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->RouteNameEval = $routeNameEvalFactory->getInstance();
    }

    public function getAdapterFor(ActivityContext $context): ActivityContextAdapter
    {
        return new ActivityContextAdapter(
            $context,
            $this->WeatherForecast,
            $this->TrainingRepository,
            $this->RouteNameEval,
            $this->logger
            ,
            $this->translator
        );
    }
}
