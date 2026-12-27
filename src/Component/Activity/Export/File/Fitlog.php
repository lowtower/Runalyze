<?php

declare(strict_types=1);

namespace App\Component\Activity\Export\File;

use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\RouteSeriesLoop;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Data\TrackSeriesLoop;
use App\Component\Activity\Pause\Pause;
use SimpleXMLElement;

/**
 * Create exporter for fitlog files
 *
 * @author Hannes Christiansen
 */
class Fitlog extends AbstractFileExporter
{
    protected SimpleXMLElement $XML;

    protected SimpleXMLElement $Activity;

    public function isPossible(): bool
    {
        return true;
    }

    /**
     * Get extension
     */
    public function extension(): string
    {
        return 'fitlog';
    }

    protected function mimeType(): string
    {
        return 'application/fitlog+xml';
    }

    public function enum(): int
    {
        return Types::FITLOG;
    }

    /**
     * Export
     */
    protected function createFile(): void
    {
        $this->XML = new SimpleXMLElement($this->emptyXml());
        $this->Activity = $this->XML->AthleteLog->Activity;

        $this->setGeneralInfo();
        $this->setTrack();

        $this->FileContent = (string) $this->XML->asXML();

        $this->formatFileContentAsXML();
    }

    protected function setGeneralInfo(): void
    {
        $this->Activity->addAttribute('StartTime', $this->timeToString());

        $this->Activity->Duration->addAttribute('TotalSeconds', (string) $this->Context->activity()->duration());
        $this->Activity->Distance->addAttribute('TotalMeters', (string) (1000 * $this->Context->activity()->distance()));
        $this->Activity->Calories->addAttribute('TotalCal', (string) $this->Context->activity()->energy());
        $this->Activity->Name = $this->title();
        $this->Activity->Notes = $this->notes();
        $this->Activity->Category->addAttribute('Name', $this->sportName());
    }

    /**
     * Add track to xml
     */
    protected function setTrack(): void
    {
        if (! $this->Context->hasTrackdata()) {
            return;
        }

        $timeline = ElapsedTimeline::fromTrackdata($this->Context->trackdata());
        $Trackdata = new TrackSeriesLoop($this->Context->trackdata());
        $Route = ($this->Context->hasRoute() && $this->Context->route()->hasPositionData())
            ? new RouteSeriesLoop($this->Context->route()) : null;

        $hasElevation = $this->Context->hasRoute() && $this->Context->route()->hasOriginalElevations();
        $hasHeartrate = $this->Context->trackdata()
            ->has(TrackSeries::HEARTRATE);

        $Track = $this->Activity->addChild('Track');
        $Track->addAttribute('StartTime', $this->timeToString());

        do {
            $Point = $Track->addChild('pt');
            $Point->addAttribute('tm', (string) $timeline->elapsedTimeAt($Trackdata->index()));

            if ($Route instanceof RouteSeriesLoop) {
                $coordinate = $Route->coordinate();
                $Point->addAttribute('lat', (string) $coordinate->getLatitude());
                $Point->addAttribute('lon', (string) $coordinate->getLongitude());
                $elevation = $Route->current(RouteSeries::ELEVATIONS_ORIGINAL);

                if ($hasElevation && is_numeric($elevation)) {
                    $Point->addAttribute('ele', (string) $elevation);
                }

                $Route->nextStep();
            }

            $heartRate = $Trackdata->current(TrackSeries::HEARTRATE);

            if ($hasHeartrate && is_numeric($heartRate)) {
                $Point->addAttribute('hr', (string) $heartRate);
            }
        } while ($Trackdata->nextStep());

        $this->addPauses($timeline->pauses());
    }

    /**
     * @param array<int, Pause> $pauses pauses in elapsed time
     */
    private function addPauses(array $pauses): void
    {
        if ($pauses === []) {
            return;
        }

        $trackClock = $this->Activity->addChild('TrackClock');

        foreach ($pauses as $pause) {
            $element = $trackClock->addChild('Pause');
            $element->addAttribute('EndTime', $this->timeToString($pause->getTimeIndex() + (int) $pause->getDuration()));
            $element->addAttribute('StartTime', $this->timeToString($pause->getTimeIndex()));
        }
    }

    /**
     * Get empty xml
     */
    protected function emptyXml(): string
    {
        return '<FitnessWorkbook xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns="http://www.zonefivesoftware.com/xmlschemas/FitnessLogbook/v2">
 <AthleteLog>
  <Athlete />
  <Activity>
   <Duration />
   <Distance />
   <Calories />
   <Name />
   <Notes />
   <Category />
   <Location />
  </Activity>
 </AthleteLog>
</FitnessWorkbook>';
    }
}
