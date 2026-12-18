<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForArray;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithRoute;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Calculation\Math\MovingAverage\Kernel\Uniform;
use Runalyze\Calculation\Route\Gradient;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TrackChartData
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @return list<array{int|float, float|null}>
     */
    public function points(DataCollector $collector): array
    {
        $data = $collector->data();
        ksort($data, SORT_NUMERIC);
        $points = [];

        foreach ($data as $x => $value) {
            $coordinate = is_int($x) ? $x : (float) $x;
            $points[] = [$coordinate, is_numeric($value) && is_finite((float) $value) ? (float) $value : null];
        }

        return $points;
    }

    /**
     * @return array<string, mixed>
     */
    public function xAxis(int $axisType, DistanceUnitSystem $distanceUnit): array
    {
        return match ($axisType) {
            DataCollector::X_AXIS_TIME => [
                'tooltipLabel' => $this->translator->trans('at'),
                'formatter' => [
                    'kind' => 'duration',
                ],
            ],
            DataCollector::X_AXIS_DISTANCE => [
                'tooltipLabel' => $this->translator->trans('at'),
                'formatter' => [
                    'factor' => $distanceUnit->distanceToPreferredUnitFactor(),
                    'unit' => $distanceUnit->distanceUnit(),
                ],
            ],
            default => [
                'show' => false,
            ],
        };
    }

    public function elevation(ActivityPresentationContext $context, bool $forceOriginal = false): ?DataCollector
    {
        if (! $context->hasRoute() || ! $context->hasTrackdata()) {
            return null;
        }

        $route = $context->route();
        $trackdata = $context->trackdata();
        $key = $route->hasCorrectedElevations() && ! $forceOriginal ? Route::ELEVATIONS_CORRECTED : Route::ELEVATIONS_ORIGINAL;

        if (! $route->has($key) || $route->num() !== $trackdata->num()) {
            return null;
        }

        return new DataCollectorWithRoute($trackdata, $key, $route, $this->translator, activityView: $context->activityPlotSettings());
    }

    public function gradient(ActivityPresentationContext $context): ?DataCollector
    {
        $values = $this->gradientValues($context);

        return $values === [] ? null : new DataCollectorForArray($context->trackdata(), $values, translator: $this->translator, activityView: $context->activityPlotSettings());
    }

    /**
     * @return list<float>
     */
    public function gradientValues(ActivityPresentationContext $context): array
    {
        if (! $context->hasRoute() || ! $context->hasTrackdata()) {
            return [];
        }

        $route = $context->route();
        $trackdata = $context->trackdata();

        if (! $route->hasElevations() || ! $trackdata->has(Trackdata::DISTANCE) || $trackdata->num() < 2 || $route->num() !== $trackdata->num()) {
            return [];
        }

        $gradient = new Gradient();
        $gradient->setDataFrom($route, $trackdata);
        $gradient->setMovingAverageKernel(new Uniform(20));
        $gradient->calculate();

        return array_values($gradient->getSeries());
    }

    public function routeDistance(ActivityPresentationContext $context): ?DataCollector
    {
        $trackdata = $context->trackdata();

        if ($context->hasRoute()
            && ! $context->hideMap()
            && $context->route()->hasPositionData()
            && $context->route()->num() === $trackdata->num()
            && $trackdata->has(Trackdata::TIME)
            && $trackdata->has(Trackdata::DISTANCE)) {
            return new DataCollector($trackdata, Trackdata::DISTANCE, $this->translator, activityView: $context->activityPlotSettings());
        }

        return null;
    }

    /**
     * @return array{activityId: int, mode: 'time'|'distance', distanceByTime?: list<array{int|float, int|float|null}>}|null
     */
    public function route(?int $activityId, int $axisType, ?DataCollector $routeDistance): ?array
    {
        if ($activityId === null || $activityId <= 0 || ! $routeDistance instanceof DataCollector || $routeDistance->xAxis() !== $axisType) {
            return null;
        }

        return match ($axisType) {
            DataCollector::X_AXIS_TIME => [
                'activityId' => $activityId,
                'mode' => 'time',
                'distanceByTime' => $this->points($routeDistance),
            ],
            DataCollector::X_AXIS_DISTANCE => [
                'activityId' => $activityId,
                'mode' => 'distance',
            ],
            default => null,
        };
    }
}
