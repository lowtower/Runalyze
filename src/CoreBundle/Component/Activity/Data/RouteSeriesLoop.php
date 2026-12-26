<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

use League\Geotools\Coordinate\CoordinateInterface;
use Runalyze\Bundle\CoreBundle\Component\Map\GpsDistance;

final class RouteSeriesLoop extends AbstractSeriesLoop
{
    public function __construct(
        private readonly RouteSeries $route
    ) {
        parent::__construct($route);
    }

    public function geohash(): string
    {
        return (string) $this->current(RouteSeries::GEOHASHES);
    }

    public function coordinate(): CoordinateInterface
    {
        return $this->decodedGeohash($this->geohash())->getCoordinate();
    }

    /**
     * Calculate distance of current step from latitude/longitude
     */
    public function calculatedStepDistance(): float
    {
        $LastGeohash = $this->decodedGeohash($this->Object->at($this->LastIndex, RouteSeries::GEOHASHES))->getCoordinate();
        $IndexGeohash = $this->decodedGeohash($this->Object->at($this->Index, RouteSeries::GEOHASHES))->getCoordinate();

        return GpsDistance::between(
            (float) $LastGeohash->getLatitude(),
            (float) $LastGeohash->getLongitude(),
            (float) $IndexGeohash->getLatitude(),
            (float) $IndexGeohash->getLongitude()
        );
    }

    /**
     * @return array<int, mixed>
     */
    public function sliceElevation(): array
    {
        if ($this->route->hasCorrectedElevations()) {
            return $this->slice(RouteSeries::ELEVATIONS_CORRECTED);
        }

        return $this->slice(RouteSeries::ELEVATIONS_ORIGINAL);
    }

    protected function createNewObject(array $data): RouteSeries
    {
        return new RouteSeries($data);
    }
}
