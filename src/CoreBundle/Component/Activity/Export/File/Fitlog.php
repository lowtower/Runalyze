<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;

use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Util\LocalTime;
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

    /**
     * Get string for timestamp in xml
     */
    final protected function timeToString(int $time): string
    {
        return LocalTime::date('c', $time);
    }

    protected function setGeneralInfo(): void
    {
        $this->Activity->addAttribute('StartTime', $this->timeToString($this->Context->activity()->timestamp()));

        $this->Activity->Duration->addAttribute('TotalSeconds', (string) $this->Context->activity()->duration());
        $this->Activity->Distance->addAttribute('TotalMeters', (string) (1000 * $this->Context->activity()->distance()));
        $this->Activity->Calories->addAttribute('TotalCal', (string) $this->Context->activity()->energy());
    }

    /**
     * Add track to xml
     */
    protected function setTrack(): void
    {
        if (! $this->Context->hasTrackdata()) {
            return;
        }

        $Starttime = $this->Context->activity()
            ->timestamp();
        $Trackdata = new Trackdata\Loop($this->Context->trackdata(), $this->translator);
        $Route = ($this->Context->hasRoute() && $this->Context->route()->hasPositionData())
            ? new Route\Loop($this->Context->route()) : null;

        $hasHeartrate = $this->Context->trackdata()
            ->has(Trackdata\Entity::HEARTRATE);

        $Track = $this->Activity->addChild('Track');
        $Track->addAttribute('StartTime', $this->timeToString($Starttime));

        do {
            $Point = $Track->addChild('pt');
            $Point->addAttribute('tm', (string) $Trackdata->time());

            if ($Route instanceof Route\Loop) {
                $Point->addAttribute('lat', $Route->latitude());
                $Point->addAttribute('lon', $Route->longitude());
                $Point->addAttribute('ele', (string) $Route->current(Route\Entity::ELEVATIONS_ORIGINAL));
                $Route->nextStep();
            }

            if ($hasHeartrate) {
                $Point->addAttribute('hr', (string) $Trackdata->current(Trackdata\Entity::HEARTRATE));
            }
        } while ($Trackdata->nextStep());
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
   <Category />
   <Location />
  </Activity>
 </AthleteLog>
</FitnessWorkbook>';
    }
}
