<?php

declare(strict_types=1);

namespace App\Component\Activity\Export\File;

use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\RouteSeriesLoop;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Data\TrackSeriesLoop;
use SimpleXMLElement;

/**
 * Create exporter for gpx files
 *
 * @author Hannes Christiansen
 */
class Gpx extends AbstractFileExporter
{
    protected SimpleXMLElement $XML;

    protected SimpleXMLElement $Track;

    public function isPossible(): bool
    {
        return $this->Context->hasRoute() && $this->Context->route()
            ->hasPositionData();
    }

    public function extension(): string
    {
        return 'gpx';
    }

    protected function mimeType(): string
    {
        return 'application/gpx+xml';
    }

    public function enum(): int
    {
        return Types::GPX;
    }

    protected function createFile(): void
    {
        $this->XML = new SimpleXMLElement($this->emptyXml());
        $this->Track = $this->XML->trk->trkseg;

        $this->setGeneralInfo();
        $this->setTrack();

        $this->FileContent = (string) $this->XML->asXML();

        $this->formatFileContentAsXML();
    }

    private function setGeneralInfo(): void
    {
        $this->XML->metadata->name = $this->title();
        $this->XML->metadata->desc = $this->notes();
        $this->XML->trk->name = $this->title();
        $this->XML->trk->type = $this->sportName();
    }

    protected function setTrack(): void
    {
        $timeline = ElapsedTimeline::fromTrackdata($this->Context->trackdata());
        $Trackdata = new TrackSeriesLoop($this->Context->trackdata());
        $Route = new RouteSeriesLoop($this->Context->route());

        $hasElevation = $this->Context->route()
            ->hasOriginalElevations();
        $hasHeartrate = $this->Context->trackdata()
            ->has(TrackSeries::HEARTRATE);

        do {
            if ($Trackdata->index() > 0 && $timeline->hasPauseBefore($Trackdata->index())) {
                $this->Track = $this->XML->trk->addChild('trkseg');
            }

            $coordinate = $Route->coordinate();
            $Trackpoint = $this->Track->addChild('trkpt');
            if (abs((float) $coordinate->getLatitude()) > 1e-5 || abs((float) $coordinate->getLongitude()) > 1e-5) {
                $Trackpoint->addAttribute('lat', (string) $coordinate->getLatitude());
                $Trackpoint->addAttribute('lon', (string) $coordinate->getLongitude());
            }

            $elevation = $Route->current(RouteSeries::ELEVATIONS_ORIGINAL);

            if ($hasElevation && is_numeric($elevation)) {
                $Trackpoint->addChild('ele', (string) $elevation);
            }

            $Trackpoint->addChild('time', $this->timeToString($timeline->elapsedTimeAt($Trackdata->index())));
            $heartRate = $Trackdata->current(TrackSeries::HEARTRATE);

            if ($hasHeartrate && is_numeric($heartRate)) {
                $ext = $Trackpoint->addChild('extensions');
                $tpe = $ext->addChild('gpxtpx:TrackPointExtension', '', 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1');
                $tpe->addChild('gpxtpx:hr', (string) $heartRate);
            }
        } while ($Trackdata->nextStep() && $Route->nextStep());
    }

    protected function emptyXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="Runalyze"
  xsi:schemaLocation="http://www.topografix.com/GPX/1/1 http://www.topografix.com/GPX/1/1/gpx.xsd http://www.garmin.com/xmlschemas/GpxExtensions/v3 http://www.garmin.com/xmlschemas/GpxExtensionsv3.xsd http://www.garmin.com/xmlschemas/TrackPointExtension/v1 http://www.garmin.com/xmlschemas/TrackPointExtensionv1.xsd"
  xmlns="http://www.topografix.com/GPX/1/1"
  xmlns:gpxtpx="http://www.garmin.com/xmlschemas/TrackPointExtension/v1"
  xmlns:gpxx="http://www.garmin.com/xmlschemas/GpxExtensions/v3" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
 <metadata>
  <name />
  <desc />
 </metadata>
 <trk>
  <name />
  <type />
  <trkseg>
  </trkseg>
 </trk>
</gpx>';
    }
}
