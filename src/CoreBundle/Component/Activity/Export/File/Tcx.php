<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;

use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use SimpleXMLElement;

/**
 * Create exporter for tcx files
 *
 * @author Hannes Christiansen
 */
class Tcx extends AbstractFileExporter
{
    protected SimpleXMLElement $XML;

    protected SimpleXMLElement $Activity;

    protected bool $HasRoute = false;

    private ElapsedTimeline $timeline;

    /**
     * @var array<int, SimpleXMLElement> the key is the index of the first point of the lap
     */
    private array $laps = [];

    /**
     * @var array<string, bool> indicators if route has specific data, use const from Route\Entity as array key
     */
    protected array $RouteHas = [];

    /**
     * @var array<string, bool> indicators if trackdata has specific data, use const from Trackdata\Entity as array key
     */
    protected array $TrackdataHas = [];

    public function isPossible(): bool
    {
        return $this->Context->hasTrackdata() && $this->Context->trackdata()
            ->has(Trackdata\Entity::TIME);
    }

    /**
     * Get extension
     */
    public function extension(): string
    {
        return 'tcx';
    }

    protected function mimeType(): string
    {
        return 'application/tcx+xml';
    }

    public function enum(): int
    {
        return Types::TCX;
    }

    /**
     * Export
     */
    protected function createFile(): void
    {
        $this->XML = new SimpleXMLElement($this->emptyXml());
        $this->Activity = $this->XML->Activities->Activity;

        $this->timeline = ElapsedTimeline::fromTrackdata($this->Context->trackdata());
        $this->laps = [];

        $this->setInternalIndicators();
        $this->setGeneralInfo();
        $this->setLaps();

        $this->FileContent = (string) $this->XML->asXML();

        $this->formatFileContentAsXML();
    }

    /**
     * Fill internal arrays $TrackdataHas and $RouteHas
     */
    protected function setInternalIndicators(): void
    {
        $this->setInternalIndicatorsForRoute();
        $this->setInternalIndicatorsForTrackdata();
    }

    /**
     * Fill internal array $RouteHas
     */
    protected function setInternalIndicatorsForRoute(): void
    {
        if ($this->Context->hasRoute()) {
            $this->HasRoute = true;
            $this->RouteHas[Route\Entity::GEOHASHES] = $this->Context->route()->hasGeohashes();
            $this->RouteHas[Route\Entity::ELEVATIONS_ORIGINAL] = $this->Context->route()->hasOriginalElevations();
        } else {
            $this->HasRoute = false;
        }
    }

    /**
     * Fill internal array $TrackdataHas
     */
    protected function setInternalIndicatorsForTrackdata(): void
    {
        $this->TrackdataHas[Trackdata\Entity::DISTANCE] = $this->Context->trackdata()->has(Trackdata\Entity::DISTANCE);
        $this->TrackdataHas[Trackdata\Entity::HEARTRATE] = $this->Context->trackdata()->has(Trackdata\Entity::HEARTRATE);
        $this->TrackdataHas[Trackdata\Entity::CADENCE] = $this->Context->trackdata()->has(Trackdata\Entity::CADENCE);
        $this->TrackdataHas[Trackdata\Entity::POWER] = $this->Context->trackdata()->has(Trackdata\Entity::POWER);
        $this->TrackdataHas[Trackdata\Entity::PACE] = $this->Context->trackdata()->has(Trackdata\Entity::PACE);
    }

    protected function setGeneralInfo(): void
    {
        $this->Activity->addChild('Id', $this->timeToString());
    }

    /**
     * Add all laps to xml
     */
    protected function setLaps(): void
    {
        $Loop = new Trackdata\Loop($this->Context->trackdata());

        while (! $Loop->isAtEnd()) {
            if ($this->TrackdataHas[Trackdata\Entity::DISTANCE]) {
                $Loop->nextKilometer();
            } else {
                $Loop->goToEnd();
            }

            $TimeInSeconds = $Loop->difference(Trackdata\Entity::TIME);

            $Lap = $this->Activity->addChild('Lap');
            $Lap->addAttribute('StartTime', $this->timeToString($this->timeline->elapsedTimeWithoutPauseBefore($Loop->lastIndex())));
            $Lap->addChild('TotalTimeSeconds', (string) $TimeInSeconds);
            $Lap->addChild('DistanceMeters', (string) (1000 * $Loop->difference(Trackdata\Entity::DISTANCE)));

            if ($this->TrackdataHas[Trackdata\Entity::HEARTRATE]) {
                $this->addHeartRateTo($Lap, 'AverageHeartRateBpm', $Loop->average(Trackdata\Entity::HEARTRATE));
                $this->addHeartRateTo($Lap, 'MaximumHeartRateBpm', $Loop->max(Trackdata\Entity::HEARTRATE));
            }

            $Lap->addChild('Intensity', 'Active');
            $Lap->addChild('TriggerMethod', 'Distance');

            $this->laps[$Loop->lastIndex()] = $Lap;

            // TODO: Calories?
        }

        $this->setTrack();
    }

    /**
     * Add track to all laps to xml
     */
    protected function setTrack(): void
    {
        $Trackdata = new Trackdata\Loop($this->Context->trackdata());

        $Route = $this->HasRoute ? new Route\Loop($this->Context->route()) : null;
        $lap = null;
        $track = null;

        do {
            $index = $Trackdata->index();
            $startsLap = isset($this->laps[$index]);
            $lap = $this->laps[$index] ?? $lap;

            if ($startsLap || $this->timeline->hasPauseBefore($index)) {
                $track = $lap?->addChild('Track');
            }

            if ($track instanceof SimpleXMLElement) {
                $Trackpoint = $track->addChild('Trackpoint');
                $Trackpoint->addChild('Time', $this->timeToString($this->timeline->elapsedTimeAt($index)));

                if ($Route instanceof Route\Loop) {
                    $this->addRouteDetailsTo($Trackpoint, $Route);
                }

                $this->addTrackdataDetailsTo($Trackpoint, $Trackdata);
            }

            $Route?->nextStep();
        } while ($Trackdata->nextStep());
    }

    protected function addRouteDetailsTo(SimpleXMLElement $trackpoint, Route\Loop $routeLoop): void
    {
        if ($this->RouteHas[Route\Entity::GEOHASHES]) {
            $Position = $trackpoint->addChild('Position');
            $coordinate = $routeLoop->coordinate();
            $Position->addChild('LatitudeDegrees', (string) $coordinate->getLatitude());
            $Position->addChild('LongitudeDegrees', (string) $coordinate->getLongitude());
        }

        $elevation = $routeLoop->current(Route\Entity::ELEVATIONS_ORIGINAL);

        if ($this->RouteHas[Route\Entity::ELEVATIONS_ORIGINAL] && is_numeric($elevation)) {
            $trackpoint->addChild('AltitudeMeters', (string) $elevation);
        }
    }

    /**
     * The schema allows only whole beats per minute.
     */
    private function addHeartRateTo(SimpleXMLElement $element, string $name, float|int|string|null $heartRate): void
    {
        if (is_numeric($heartRate)) {
            $element->addChild($name)
                ->addChild('Value', (string) round((float) $heartRate));
        }
    }

    protected function addTrackdataDetailsTo(SimpleXMLElement $trackpoint, Trackdata\Loop $trackdataLoop): void
    {
        if ($this->TrackdataHas[Trackdata\Entity::DISTANCE]) {
            $trackpoint->addChild('DistanceMeters', (string) (1000 * $trackdataLoop->distance()));
        }

        if ($this->TrackdataHas[Trackdata\Entity::HEARTRATE]) {
            $this->addHeartRateTo($trackpoint, 'HeartRateBpm', $trackdataLoop->current(Trackdata\Entity::HEARTRATE));
        }

        $cadence = $trackdataLoop->current(Trackdata\Entity::CADENCE);

        if ($this->TrackdataHas[Trackdata\Entity::CADENCE] && is_numeric($cadence)) {
            $trackpoint->addChild('Cadence', (string) $cadence);
        }

        if ($this->TrackdataHas[Trackdata\Entity::POWER] || $this->TrackdataHas[Trackdata\Entity::PACE]) {
            $TPX = $trackpoint->addChild('Extensions')
                ->addChild('TPX', '', 'http://www.garmin.com/xmlschemas/ActivityExtension/v2');

            if ($this->TrackdataHas[Trackdata\Entity::PACE]) {
                $TPX->addChild('Speed', (string) ($this->convertPaceToSpeed((int) $trackdataLoop->current(Trackdata\Entity::PACE))));
            }

            $power = $trackdataLoop->current(Trackdata\Entity::POWER);

            if ($this->TrackdataHas[Trackdata\Entity::POWER] && is_numeric($power)) {
                $TPX->addChild('Watts', (string) $power);
            }
        }
    }

    protected function convertPaceToSpeed(int $pace): float
    {
        if ($pace === 0) {
            return 0.0;
        }

        return 1000 / $pace;
    }

    /**
     * Get empty xml
     */
    protected function emptyXml(): string
    {
        return '<TrainingCenterDatabase xmlns="http://www.garmin.com/xmlschemas/TrainingCenterDatabase/v2" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.garmin.com/xmlschemas/TrainingCenterDatabase/v2 http://www.garmin.com/xmlschemas/TrainingCenterDatabasev2.xsd" xmlns:ns3="http://www.garmin.com/xmlschemas/ActivityExtension/v2">
	<Activities>
		<Activity>
		</Activity>
	</Activities>
	<Author xsi:type="Application_t">
		<Name>Runalyze</Name>
	</Author>
</TrainingCenterDatabase>';
    }
}
