<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Component\Activity\BestEffort\BestEffortUpdater;
use App\Entity\Account;
use App\Entity\Route;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Import\ElevationCorrection;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;

#[AsEntityListener(event: 'prePersist', lazy: true, entity: Route::class)]
#[AsEntityListener(event: 'preUpdate', lazy: true, entity: Route::class)]
#[AsEntityListener(event: 'postUpdate', lazy: true, entity: Route::class)]
class RouteListener
{
    public function __construct(
        protected ConfigurationManager $ConfigurationManager,
        protected ElevationCorrection $ElevationCorrection,
        private readonly BestEffortUpdater $bestEffortUpdater
    ) {}

    public function prePersist(Route $route): void
    {
        // #TSC if we have barometric data, no correction will be done (although the user wants it)
        if ($route->getElevationsCorrected() === null
            && ! $route->getAltitudeBarometric()
            && $this->userWantsElevationsToBeCorrected($route->getAccount())) {
            $route->getAdapter()
                ->correctElevation($this->ElevationCorrection);
        }

        // Without a series, the totals of the device or of the activity form are kept.
        if ($route->hasElevations()) {
            $this->calculateElevation($route);
        }
    }

    public function preUpdate(Route $route, PreUpdateEventArgs $args): void
    {
        if ($this->hasChangedElevations($args)) {
            $this->calculateElevation($route);
        }
    }

    public function postUpdate(Route $route, PostUpdateEventArgs $args): void
    {
        $routeId = $route->getId();
        $accountId = $route->getAccount()->getId();
        $changes = $args->getObjectManager()->getUnitOfWork()->getEntityChangeSet($route);

        if ($routeId !== null && $accountId !== null && array_intersect_key($changes, [
            'elevationsCorrected' => true,
            'elevationsOriginal' => true,
        ]) !== []) {
            $this->bestEffortUpdater->updateForRoute($routeId, $accountId);
        }
    }

    protected function hasChangedElevations(PreUpdateEventArgs $args): bool
    {
        /** @var Route $route */
        $route = $args->getObject();

        return
            $args->hasChangedField('elevationsCorrected') || (
                $args->hasChangedField('elevationsOriginal')
                && $route->getElevationsCorrected() === null
            )
        ;
    }

    protected function calculateElevation(Route $route): void
    {
        $configuration = $this->ConfigurationManager->getList($route->getAccount())
            ->getActivityView();

        $route->getAdapter()
            ->calculateElevation(
                $configuration->getElevationCalculationMethod(),
                $configuration->getElevationCalculationThreshold()
            );
    }

    protected function userWantsElevationsToBeCorrected(Account $account): bool
    {
        return $this->ConfigurationManager->getList($account)
            ->getActivityForm()
            ->isAutomaticElevationCorrectionActivated();
    }
}
