<?php

declare(strict_types=1);

namespace App\Component\Activity\Export\File;

use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\RouteSeriesLoop;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Data\TrackSeriesLoop;
use App\Component\Sport\InternalSport;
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
     * @var array<string, bool> indicators if route has specific data, use const from RouteSeries as array key
     */
    protected array $RouteHas = [];

    /**
     * @var array<string, bool> indicators if trackdata has specific data, use const from TrackSeries as array key
     */
    protected array $TrackdataHas = [];

    public function isPossible(): bool
    {
        return $this->Context->hasTrackdata() && $this->Context->trackdata()
            ->has(TrackSeries::TIME);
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
        $this->setNotes();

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
            $this->RouteHas[RouteSeries::GEOHASHES] = $this->Context->route()->hasGeohashes();
            $this->RouteHas[RouteSeries::ELEVATIONS_ORIGINAL] = $this->Context->route()->hasOriginalElevations();
        } else {
            $this->HasRoute = false;
        }
    }

    /**
     * Fill internal array $TrackdataHas
     */
    protected function setInternalIndicatorsForTrackdata(): void
    {
        $this->TrackdataHas[TrackSeries::DISTANCE] = $this->Context->trackdata()->has(TrackSeries::DISTANCE);
        $this->TrackdataHas[TrackSeries::HEARTRATE] = $this->Context->trackdata()->has(TrackSeries::HEARTRATE);
        $this->TrackdataHas[TrackSeries::CADENCE] = $this->Context->trackdata()->has(TrackSeries::CADENCE);
        $this->TrackdataHas[TrackSeries::POWER] = $this->Context->trackdata()->has(TrackSeries::POWER);
        $this->TrackdataHas[TrackSeries::PACE] = $this->Context->trackdata()->has(TrackSeries::PACE);
    }

    protected function setGeneralInfo(): void
    {
        $this->Activity->addAttribute('Sport', match ($this->Context->sport()->internalSport) {
            InternalSport::Running => 'Running',
            InternalSport::Cycling, InternalSport::EMtbMountain => 'Biking',
            default => 'Other',
        });
        $this->Activity->addChild('Id', $this->timeToString());
    }

    /**
     * The format has no title, and the notes must follow the laps.
     */
    private function setNotes(): void
    {
        $notes = implode(PHP_EOL . PHP_EOL, array_filter([$this->title(), $this->notes()], static fn (string $text): bool => $text !== ''));

        if ($notes !== '') {
            $this->Activity->Notes = $notes;
        }
    }

    /**
     * Add all laps to xml
     */
    protected function setLaps(): void
    {
        $Loop = new TrackSeriesLoop($this->Context->trackdata());
        $exportedEnergy = 0;

        while (! $Loop->isAtEnd()) {
            if ($this->TrackdataHas[TrackSeries::DISTANCE]) {
                $Loop->nextKilometer();
            } else {
                $Loop->goToEnd();
            }

            $TimeInSeconds = $Loop->difference(TrackSeries::TIME);

            $Lap = $this->Activity->addChild('Lap');
            $Lap->addAttribute('StartTime', $this->timeToString($this->timeline->elapsedTimeWithoutPauseBefore($Loop->lastIndex())));
            $Lap->addChild('TotalTimeSeconds', (string) $TimeInSeconds);
            $Lap->addChild('DistanceMeters', (string) (1000 * $Loop->difference(TrackSeries::DISTANCE)));

            $energy = $this->energyUntil($Loop->time());
            $Lap->addChild('Calories', (string) ($energy - $exportedEnergy));
            $exportedEnergy = $energy;

            if ($this->TrackdataHas[TrackSeries::HEARTRATE]) {
                $this->addHeartRateTo($Lap, 'AverageHeartRateBpm', $Loop->average(TrackSeries::HEARTRATE));
                $this->addHeartRateTo($Lap, 'MaximumHeartRateBpm', $Loop->max(TrackSeries::HEARTRATE));
            }

            $Lap->addChild('Intensity', 'Active');
            $Lap->addChild('TriggerMethod', 'Distance');

            $this->laps[$Loop->lastIndex()] = $Lap;
        }

        $this->setTrack();
    }

    /**
     * Only the energy of the whole activity is known, so it is distributed evenly over the time.
     */
    private function energyUntil(int $time): int
    {
        $times = $this->Context->trackdata()
            ->get(TrackSeries::TIME);
        $duration = (int) end($times);

        return $duration > 0 ? (int) round((int) $this->Context->activity()->energy() * $time / $duration) : 0;
    }

    /**
     * Add track to all laps to xml
     */
    protected function setTrack(): void
    {
        $Trackdata = new TrackSeriesLoop($this->Context->trackdata());

        $Route = $this->HasRoute ? new RouteSeriesLoop($this->Context->route()) : null;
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

                if ($Route instanceof RouteSeriesLoop) {
                    $this->addRouteDetailsTo($Trackpoint, $Route);
                }

                $this->addTrackdataDetailsTo($Trackpoint, $Trackdata);
            }

            $Route?->nextStep();
        } while ($Trackdata->nextStep());
    }

    protected function addRouteDetailsTo(SimpleXMLElement $trackpoint, RouteSeriesLoop $routeLoop): void
    {
        if ($this->RouteHas[RouteSeries::GEOHASHES]) {
            $Position = $trackpoint->addChild('Position');
            $coordinate = $routeLoop->coordinate();
            $Position->addChild('LatitudeDegrees', (string) $coordinate->getLatitude());
            $Position->addChild('LongitudeDegrees', (string) $coordinate->getLongitude());
        }

        $elevation = $routeLoop->current(RouteSeries::ELEVATIONS_ORIGINAL);

        if ($this->RouteHas[RouteSeries::ELEVATIONS_ORIGINAL] && is_numeric($elevation)) {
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

    protected function addTrackdataDetailsTo(SimpleXMLElement $trackpoint, TrackSeriesLoop $trackdataLoop): void
    {
        if ($this->TrackdataHas[TrackSeries::DISTANCE]) {
            $trackpoint->addChild('DistanceMeters', (string) (1000 * $trackdataLoop->distance()));
        }

        if ($this->TrackdataHas[TrackSeries::HEARTRATE]) {
            $this->addHeartRateTo($trackpoint, 'HeartRateBpm', $trackdataLoop->current(TrackSeries::HEARTRATE));
        }

        $cadence = $trackdataLoop->current(TrackSeries::CADENCE);

        if ($this->TrackdataHas[TrackSeries::CADENCE] && is_numeric($cadence)) {
            $trackpoint->addChild('Cadence', (string) $cadence);
        }

        if ($this->TrackdataHas[TrackSeries::POWER] || $this->TrackdataHas[TrackSeries::PACE]) {
            $TPX = $trackpoint->addChild('Extensions')
                ->addChild('TPX', '', 'http://www.garmin.com/xmlschemas/ActivityExtension/v2');

            if ($this->TrackdataHas[TrackSeries::PACE]) {
                $TPX->addChild('Speed', (string) ($this->convertPaceToSpeed((int) $trackdataLoop->current(TrackSeries::PACE))));
            }

            $power = $trackdataLoop->current(TrackSeries::POWER);

            if ($this->TrackdataHas[TrackSeries::POWER] && is_numeric($power)) {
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
