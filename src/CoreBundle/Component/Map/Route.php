<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Map;

use League\Geotools\Geohash\Geohash;
use League\Geotools\Geotools;

/**
 * @phpstan-type MarkerIcon array{type: 'distance', distance: int}|array{type: 'start'|'end'|'pause'}
 * @phpstan-type MarkerData array{position: array{float, float}, icon: MarkerIcon, tooltip: string}
 * @phpstan-type InfoFormatter array{kind: 'distance', multiplier: float, unit: string}|array{kind: 'elapsed-time'}
 * @phpstan-type RouteData array{id: int, segments: list<array<array{float, float}>>, markers: list<MarkerData>, routeOptions: array<string, mixed>, segmentsInfoLabels?: list<string|false>, segmentsInfo?: list<array<array{float, int}>>, segmentsInfoFormatters?: list<InfoFormatter>}
 */
class Route
{
    protected int $id;

    /**
     * @var list<MarkerData>
     */
    protected array $Marker = [];

    /**
     * @var list<array<array{float, float}>>
     */
    protected array $Paths = [];

    /**
     * @var list<array<array{float, int}>>
     */
    protected array $Infos = [];

    /**
     * @var list<string|false>
     */
    protected array $InfoLabels = [];

    /**
     * @var list<InfoFormatter>
     */
    protected array $InfoFormatters = [];

    /**
     * @var array<string, mixed>
     */
    protected array $Options = [];

    public function __construct(string $id)
    {
        $this->id = (int) $id;
    }

    final public function id(): int
    {
        return $this->id;
    }

    public function isEmpty(): bool
    {
        return $this->Paths === [];
    }

    /**
     * @return RouteData
     */
    final public function data(): array
    {
        $data = [
            'id' => $this->id,
            'segments' => $this->Paths,
            'markers' => $this->Marker,
            'routeOptions' => $this->Options,
        ];

        if (count($this->Paths) === count($this->Infos)) {
            $data['segmentsInfoLabels'] = $this->InfoLabels;
            $data['segmentsInfo'] = $this->Infos;
            $data['segmentsInfoFormatters'] = $this->InfoFormatters;
        }

        return $data;
    }

    /**
     * Temporary compatibility renderer for the existing map and iframe.
     */
    final public function js(): string
    {
        $data = $this->data();
        $options = 'segments: ' . json_encode($data['segments']);

        if (isset($data['segmentsInfo'], $data['segmentsInfoLabels'], $data['segmentsInfoFormatters'])) {
            $options .= ', segmentsInfoLabels: ' . json_encode($data['segmentsInfoLabels']);
            $options .= ', segmentsInfo: ' . json_encode($data['segmentsInfo']);
            $options .= ', segmentsInfoFunctions: [' . implode(',', array_map($this->formatterJavaScript(...), $data['segmentsInfoFormatters'])) . ']';
        }

        $options .= ', markertopush: [' . implode(',', array_map($this->markerJavaScript(...), $data['markers'])) . ']';

        foreach ($data['routeOptions'] as $property => $value) {
            $options .= ', ' . $property . ': ' . json_encode($value);
        }

        return "RunalyzeLeaflet.Routes.addRoute('" . $data['id'] . "', {" . $options . '});';
    }

    /**
     * @param InfoFormatter $formatter
     */
    private function formatterJavaScript(array $formatter): string
    {
        return match ($formatter['kind']) {
            'distance' => 'function(v){return (v*' . $formatter['multiplier'] . ').toFixed(2)+' . json_encode('&nbsp;' . $formatter['unit']) . ';}',
            'elapsed-time' => 'function(v){return (new Date(v * 1000)).toUTCString().match(/(\d\d:\d\d:\d\d)/)[0];}',
        };
    }

    /**
     * @param MarkerData $marker
     */
    private function markerJavaScript(array $marker): string
    {
        $icon = $marker['icon'];
        $iconCode = match ($icon['type']) {
            'distance' => 'RunalyzeLeaflet.Routes.distIcon(' . $icon['distance'] . ')',
            'start' => 'RunalyzeLeaflet.Routes.startIcon()',
            'end' => 'RunalyzeLeaflet.Routes.endIcon()',
            'pause' => 'RunalyzeLeaflet.Routes.pauseIcon()',
        };

        return 'L.marker(' . json_encode($marker['position']) . ', {icon: ' . $iconCode . ', tooltip: ' . json_encode($marker['tooltip']) . '})';
    }

    final public function addOption(string $property, mixed $value): void
    {
        $this->Options[$property] = $value;
    }

    /**
     * @param array<array{float, float}> $path
     * @param array<array{float, int}> $info Information for each point; supply it for all segments or none.
     */
    final public function addSegment(array $path, array $info = []): void
    {
        if ($path === []) {
            return;
        }

        $this->Paths[] = $path;

        if ($info !== []) {
            $this->Infos[] = $info;
        }
    }

    /**
     * @param MarkerIcon $icon
     */
    final public function addMarker(float $lat, float $lng, array $icon, string $tooltip = ''): void
    {
        $this->Marker[] = [
            'position' => [$lat, $lng],
            'icon' => $icon,
            'tooltip' => $tooltip,
        ];
    }

    /**
     * @param MarkerIcon $icon
     */
    final public function addMarkerGeohash(string $geohash, array $icon, string $tooltip = ''): void
    {
        if ($geohash === '7zzzzzzzzzzz') {
            return;
        }

        /** @var Geohash $geohashObj */
        $geohashObj = new Geotools()->geohash()
            ->decode($geohash);
        $coordinate = $geohashObj->getCoordinate();

        $this->addMarker((float) $coordinate->getLatitude(), (float) $coordinate->getLongitude(), $icon, $tooltip);
    }

    /**
     * @return array{type: 'distance', distance: int}
     */
    final public function distIcon(int $km): array
    {
        return [
            'type' => 'distance',
            'distance' => $km,
        ];
    }

    /**
     * @return array{type: 'start'}
     */
    final public function startIcon(): array
    {
        return [
            'type' => 'start',
        ];
    }

    /**
     * @return array{type: 'end'}
     */
    final public function endIcon(): array
    {
        return [
            'type' => 'end',
        ];
    }

    /**
     * @return array{type: 'pause'}
     */
    final public function pauseIcon(): array
    {
        return [
            'type' => 'pause',
        ];
    }
}
