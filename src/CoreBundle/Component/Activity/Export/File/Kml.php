<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;

use League\Geotools\Coordinate\CoordinateInterface;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;
use SimpleXMLElement;

/**
 * Create exporter for kml files
 *
 * @author Hannes Christiansen
 */
class Kml extends AbstractFileExporter
{
    protected SimpleXMLElement $XML;

    protected string $CurrentPath = '';

    protected int $CurrentPauseIndex = 0;

    protected int $CurrentPauseTime = 0;

    protected int $NumPauses = 0;

    protected RouteSeriesLoop $RouteLoop;

    protected TrackSeriesLoop $TrackdataLoop;

    protected PauseCollection $Pauses;

    public function isPossible(): bool
    {
        return $this->Context->hasRoute() && $this->Context->route()
            ->hasPositionData();
    }

    /**
     * Get extension
     */
    public function extension(): string
    {
        return 'kml';
    }

    protected function mimeType(): string
    {
        return 'application/vnd.google-earth.kml+xml';
    }

    public function enum(): int
    {
        return Types::KML;
    }

    /**
     * Export
     */
    protected function createFile(): void
    {
        $this->XML = new SimpleXMLElement($this->emptyXml());

        $this->setGeneralInfo();
        $this->setTrack();

        $this->FileContent = (string) $this->XML->asXML();

        $this->formatFileContentAsXML();
    }

    protected function setGeneralInfo(): void
    {
        $this->XML->Folder->name = $this->nameForKml();
        $this->XML->Folder->Placemark->name = $this->nameForKml();
        $this->XML->Folder->Placemark->Style->geomColor = self::rgbToKmlColor('#FF5500');
    }

    protected function setTrack(): void
    {
        $this->prepareLoop();

        do {
            if ($this->thereWasAPause()) {
                $this->setPauseToXml();
            }

            $this->addCoordinateToCurrentPath($this->RouteLoop->coordinate());
        } while ($this->RouteLoop->nextStep() && $this->TrackdataLoop->nextStep());

        $this->addCurrentPathToXml();
    }

    protected function prepareLoop(): void
    {
        $this->RouteLoop = new RouteSeriesLoop($this->Context->route());
        $this->TrackdataLoop = new TrackSeriesLoop($this->Context->trackdata());
        $this->Pauses = $this->Context->trackdata()
            ->pauses();
        $this->NumPauses = count($this->Pauses);

        if ($this->NumPauses > 0) {
            $this->CurrentPauseTime = $this->Pauses[0]
                ->getTimeIndex();
        }
    }

    protected function thereWasAPause(): bool
    {
        return ($this->CurrentPauseIndex < $this->NumPauses) && ($this->CurrentPauseTime < $this->TrackdataLoop->time());
    }

    protected function setPauseToXml(): void
    {
        $this->addCurrentPathToXml();
        $this->CurrentPauseIndex++;

        if ($this->NumPauses > $this->CurrentPauseIndex) {
            $this->CurrentPauseTime = $this->Pauses[$this->CurrentPauseIndex]
                ->getTimeIndex();
        }
    }

    protected function addCoordinateToCurrentPath(CoordinateInterface $coordinate): void
    {
        if (abs((float) $coordinate->getLatitude()) > 1e-5 || abs((float) $coordinate->getLongitude()) > 1e-5) {
            $this->CurrentPath .= $coordinate->getLongitude() . ',' . $coordinate->getLatitude() . PHP_EOL;
        }
    }

    /**
     * Add current path as coordinates child
     */
    protected function addCurrentPathToXml(): void
    {
        $LineString = $this->XML->Folder->Placemark->MultiGeometry->addChild('LineString');
        $LineString->addChild('coordinates', $this->CurrentPath);

        $this->CurrentPath = '';
    }

    /**
     * Get name for route in kml-file
     */
    protected function nameForKml(): string
    {
        return $this->Context->dataview()
            ->date('Y-m-d') . ': ' . $this->Context->titleWithComment();
    }

    /**
     * Get empty xml
     */
    protected function emptyXml(): string
    {
        return '<kml xmlns="http://earth.google.com/kml/2.0">
  <Folder>
    <open>1</open>
    <name></name>
    <Placemark>
      <visibility>1</visibility>
      <name></name>
      <Style>
        <geomScale>2</geomScale>
        <geomColor></geomColor>
      </Style>
      <MultiGeometry></MultiGeometry>
    </Placemark>
  </Folder>
</kml>';
    }

    /**
     * Transform rgb-color (i.e. #FF7700 or FF7700) to abgr-color needed for kml
     */
    public static function rgbToKmlColor(string $rgb): string
    {
        if (strlen($rgb) === 7) {
            $rgb = substr($rgb, 1);
        }

        return 'ff' . substr($rgb, 4, 2) . substr($rgb, 2, 2) . substr($rgb, 0, 2);
    }
}
