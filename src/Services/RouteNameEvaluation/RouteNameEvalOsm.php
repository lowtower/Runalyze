<?php

namespace App\Services\RouteNameEvaluation;

use App\Component\Sport\InternalSport;
use App\Entity\Route;
use App\Entity\Sport;
use App\Services\OverpassClient;
use League\Geotools\Geohash\Geohash;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Implementation for the OSM route evaluation.
 * Calls the OSM Overpass-Rest-API and process the fetched CSV result to extract (in this order/priority):
 *  1 peaks or sattles (ordered by elevation desending)
 *  2 places
 *    a) towns/villages...; order by OSM "size"
 *    b) (alpine) huts or "restaurants"
 *    c) waters (see, lake)
 *    d) forests/woods
 *  3 hiking ways (like Kramersteig)
 *  4 tourism information's
 * in every topic the elements are sorted by alpha
 * #TSC
 */
class RouteNameEvalOsm implements RouteNameEval
{
    public const int TIMEOUT = OverpassClient::TIMEOUT;

    public const float EARTH = 6378.137;

    public const float PI = 3.1415926535898;

    public const METER_IN_DEGREE = (1 / ((2 * self::PI / 360) * self::EARTH)) / 1000;

    /**
     * Upper limit for the size of the query. The track is simplified more until it fits.
     */
    public const int AROUND_POS_LIMIT = 600;

    /**
     * @var float [m]
     */
    private const float TRACK_TOLERANCE = 5.0;

    private const array FILTERS = [
        'node' => [
            '["place"]',
            '["natural"~"peak|saddle"]',
            '["traffic_sign"="city_limit"]',
            '["tourism"~"information|alpine_hut|wilderness_hut"]',
            '["amenity"="restaurant"]',
        ],
        'way' => [
            '["landuse"="forest"]',
            '["natural"="wood"]',
            '["traffic_sign"="city_limit"]',
            '["hiking"="yes"]',
            '["sac_scale"]',
            '["tourism"~"information|alpine_hut|wilderness_hut"]',
            '["amenity"="restaurant"]',
        ],
        'relation' => [
            '["landuse"="forest"]',
            '["natural"~"wood|water"]',
        ],
    ];

    private const string SETTLEMENTS = '["place"~"^(city|borough|suburb|quarter|neighbourhood|town|village|hamlet|isolated_dwelling)$"]';

    /**
     * Virtual routes do not follow real ways and often have no named element nearby.
     *
     * @var float [m]
     */
    private const float RADIUS_FOR_SETTLEMENTS = 250.0;

    // extend the bounding-box of the min/max of the geohashes, at least by the largest radius
    public const float BOX_CORR = self::RADIUS_FOR_SETTLEMENTS;

    // configuration for the around-radius
    public const float RADIUS_LIMIT = 40.0;

    public const float RADIUS_DEFAULT = 20.0;

    public function __construct(
        private readonly OverpassClient $client,
        private readonly TrackSimplifier $trackSimplifier,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    public function isPossible(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * Retrieves the route-name and some other relevant informations for the route.
     *
     * @throws \Exception
     */
    public function evaluate(Sport $sport, Route $route, float $distance, bool $isUserWaiting = false): ?RouteNameEvalResult
    {
        if ($this->isPossible()) {
            // needed to use min/max position
            $route->synchronizeMinMaxGeohashIfRequired();

            $osmPayload = $this->createOsmPayload($route, $distance, $isUserWaiting ? OverpassClient::TIMEOUT_FOR_WAITING_USER : self::TIMEOUT);

            if ($osmPayload === null) {
                return null;
            }

            $csvResponse = $this->request($osmPayload, $isUserWaiting);
            if ($csvResponse != null) {
                $coll = new OsmCsvDataCollection($csvResponse);
                if ($coll->hasNames()) {
                    return $this->createResult($sport, $coll);
                }

                $this->logger->warning(sprintf('RouteNameEvalOsm: RouteId=%d has EMPTY result and is skipped.', $route->getId()));
            }
        }

        return null;
    }

    /**
     * @throws \RuntimeException
     */
    private function request(string $payload, bool $isUserWaiting = false): string
    {
        $response = $this->client->query($payload, $isUserWaiting, $this->isComplete(...));

        return str_replace(['|', "\t"], ['/', '|'], $response);
    }

    private function createOsmPayload(Route $route, float $distance, int $timeout = self::TIMEOUT): ?string
    {
        $min = $route->getMin();
        $max = $route->getMax();

        if ($min === null || $max === null || $distance <= 0.0) {
            return null;
        }

        $track = $this->validPoints($route);
        if ($track === []) {
            return null;
        }

        $simplifiedTrack = $this->trackSimplifier->simplify($track, self::TRACK_TOLERANCE, self::AROUND_POS_LIMIT);
        $radius = max(self::RADIUS_DEFAULT, min(self::RADIUS_LIMIT, $distance * 1000 / self::AROUND_POS_LIMIT));

        $this->logger->info('RouteNameEvalOsm: {points} points, {simplified} after the simplification, radius {radius} m.', [
            'points' => count($track),
            'simplified' => count($simplifiedTrack),
            'radius' => $radius,
        ]);

        // out is CSV (it's smaller than XML or JSON)
        // we generate the csv-output with TAB and replace it later
        $osm = '[out:csv(::type,name,"name:de",place,traffic_sign,tourism,landuse,natural,ele,hiking,sac_scale,amenity;true;"\t")]';
        $osm .= sprintf('[timeout:%d]', $timeout);

        // set a (bounding)box for better performance
        /** @var Geohash $geohashMin */
        $geohashMin = new Geohash()->decode($min);
        $geoMin = $geohashMin->getCoordinate();
        /** @var Geohash $geohashMax */
        $geohashMax = new Geohash()->decode($max);
        $geoMax = $geohashMax->getCoordinate();
        $osm .= sprintf(
            '[bbox:%.6f,%.6f,%.6f,%.6f];',
            $this->addLatitude((float) $geoMin->getLatitude(), self::BOX_CORR * -1),
            $this->addLongitude((float) $geoMin->getLongitude(), (float) $geoMin->getLatitude(), self::BOX_CORR * -1),
            $this->addLatitude((float) $geoMax->getLatitude(), self::BOX_CORR),
            $this->addLongitude((float) $geoMax->getLongitude(), (float) $geoMax->getLatitude(), self::BOX_CORR)
        );

        // Overpass finds the few elements with these tags by its index. The expensive distance check must only run on them.
        foreach (self::FILTERS as $type => $filters) {
            $osm .= '(';
            foreach ($filters as $filter) {
                $osm .= $type . '["name"]' . $filter . ';';
            }

            $osm .= sprintf(')->.%s_candidates;', $type);
        }

        $positions = implode(',', array_merge(...$simplifiedTrack));
        $around = sprintf('around:%.2f,%s', $radius, $positions);
        $osm .= '(';
        foreach (array_keys(self::FILTERS) as $type) {
            $osm .= sprintf('%1$s.%1$s_candidates(%2$s);', $type, $around);
        }

        $osm .= ')->.found;';
        $osm .= sprintf(
            'if(found.count(nwr)==0){node["name"]%s(around:%.2f,%s)->.found;}',
            self::SETTLEMENTS,
            self::RADIUS_FOR_SETTLEMENTS,
            $positions
        );

        return $osm . '.found out qt;.found out count;';
    }

    /**
     * Overpass does not report an aborted query in a CSV answer. Only the last line, the number of elements, is missing.
     */
    private function isComplete(string $csv): bool
    {
        return preg_match('/^count\t/m', $csv) === 1;
    }

    /**
     * @return list<array{float, float}>
     */
    private function validPoints(Route $route): array
    {
        [$latitudes, $longitudes] = $route->getLatitudesAndLongitudes();

        return array_values(array_filter(
            array_map(null, $latitudes, $longitudes),
            static fn (array $point): bool => $point[0] != 0 && $point[1] != 0
        ));
    }

    private function addLatitude(float $lat, float $add): float
    {
        return $lat + ($add * self::METER_IN_DEGREE);
    }

    private function addLongitude(float $lon, float $lat, float $add): float
    {
        return $lon + ($add * self::METER_IN_DEGREE) / cos($lat * (self::PI / 180));
    }

    /**
     * create the result object.
     * based on the found categories it's priorizied which informations is a "route" or a "info" in the notes attribute.
     */
    public function createResult(Sport $sport, OsmCsvDataCollection $coll): ?RouteNameEvalResult
    {
        $hutSet = false;
        $waySet = false;
        $infoSet = false;

        $peak = $coll->getNames(OsmCsvData::CAT_PEAK);
        $place = $coll->getNames(OsmCsvData::CAT_PLACE);
        $hut = $coll->getNames(OsmCsvData::CAT_HUT);
        $way = $coll->getNames(OsmCsvData::CAT_WAY);
        $info = $coll->getNames(OsmCsvData::CAT_INFO);

        // first peaks and places (orte) will be the route
        $routes = array_merge($peak, $place);
        if ($routes === []) {
            // ...or use huts and ways
            $routes = array_merge($hut, $way);
            $hutSet = $hut !== [];
            $waySet = $way !== [];
            if ($routes === []) {
                // anywhere empty, use at least the info category :-(
                $routes = $info;
                $infoSet = $info !== [];
            }
        }

        // if we hiking, but no peak is set, but huts available...
        // special case "hüttenwandern" without peaks
        if (($sport->getInternalSportId() == InternalSport::Mountaineering->value || $sport->getInternalSportId() == InternalSport::CrossCountrySkiing->value)
            && $peak === [] && $hut !== [] && ! $hutSet) {
            $routes = array_merge($routes, $hut);
            $hutSet = true;
        }

        $notes = '';
        if (! $hutSet && $hut !== []) {
            $notes .= 'Verpflegung: ' . implode(', ', $hut) . PHP_EOL;
        }

        if (! $waySet && $way !== []) {
            $notes .= 'Wege: ' . implode(', ', $way) . PHP_EOL;
        }

        if (! $infoSet && $info !== []) {
            $notes .= 'Info: ' . implode(', ', $info) . PHP_EOL;
        }

        if ($routes !== [] || ! empty($notes)) {
            $r = implode(' - ', array_slice($routes, 0, $this->limitRoute($routes)));
            return new RouteNameEvalResult($r, $notes);
        }

        return null;
    }

    /**
     * limit the array to only show "full" names of the elements in the available 255 chars.
     * @param array<int, mixed> $element
     */
    private function limitRoute(array $element): int
    {
        if ($element === []) {
            return 0;
        }

        $len = 0;
        $i = 0;
        do {
            $len += strlen($element[$i]) + 3; // "+3" means " - "
        } while (++$i < count($element) && $len <= 255); // route attribute is limited to 255 chars

        if ($len >= 255) {
            return $i - 1;
        }

        return $i;
    }
}
