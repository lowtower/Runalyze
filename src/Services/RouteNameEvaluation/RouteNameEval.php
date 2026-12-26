<?php

declare(strict_types=1);

namespace App\Services\RouteNameEvaluation;

use App\Entity\Route;
use App\Entity\Sport;

/**
 * Interface for retrieving route details from a external service.
 * #TSC
 */
interface RouteNameEval
{
    public function isPossible(): bool;

    /**
     * Retrieves the route-name and some other relevant informations of the route.
     *
     * @param bool $isUserWaiting limits the lookup to one short attempt
     *
     * @throws \Exception
     */
    public function evaluate(Sport $sport, Route $route, float $distance, bool $isUserWaiting = false): ?RouteNameEvalResult;
}
