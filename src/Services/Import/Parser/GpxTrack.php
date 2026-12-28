<?php

namespace App\Services\Import\Parser;

use App\Component\Activity\Pause\Pause;
use App\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class GpxTrack extends AbstractSingleParser
{
    /**
     * @var int factor to guess pauses
     */
    public const int PAUSE_FACTOR_FROM_AVERAGE_INTERVAL = 10;

    private readonly SimpleXMLElement $Xml;

    private int $LastTimestamp = 0;

    private ?SimpleXMLElement $ExtensionXml = null;

    private bool $LookForPauses = false;

    /**
     * @var int [s] gaps larger than this value will be recognized as pause if activated
     */
    private int $LimitForPauses = 0;

    private bool $WasPaused = false;

    /**
     * @var int [s]
     */
    private int $PauseDuration = 0;

    /**
     * @var int|null [bpm]
     */
    private ?int $LastValidHeartRate = null;

    public function __construct(SimpleXMLElement $track)
    {
        parent::__construct();

        $this->checkThatActivityXmlIsValid($track);

        $this->Xml = $track;
    }

    private function checkThatActivityXmlIsValid(SimpleXMLElement $track): void
    {
        if (! property_exists($track, 'trkseg')) {
            throw new UnsupportedFileException('Given XML object does not contain any track. &lt;trkseg&gt;-tag could not be located.');
        }
    }

    public function setExtensionXML(SimpleXMLElement $xml): void
    {
        $this->ExtensionXml = $xml;
    }

    public function lookForPauses(bool $flag = true): void
    {
        $this->LookForPauses = $flag;
    }

    public function parse(): void
    {
        $this->guessLimitForPauses();
        $this->parseGeneralValues();
        $this->parseTrack();
    }

    private function parseGeneralValues(): void
    {
        $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom((string) $this->Xml->trkseg->trkpt[0]->time);

        $this->Container->Metadata->setSportName((string) $this->Xml->type);
        $this->parseNameAndDescription();
    }

    /**
     * The name of the track is preferred over the name of the file, because a file can have several tracks.
     * The description of the track is only used as title if there is no name at all.
     */
    private function parseNameAndDescription(): void
    {
        $metadata = $this->Container->Metadata;
        $name = trim((string) $this->Xml->name);
        $description = trim(strip_tags((string) $this->Xml->desc));

        if ($name !== '') {
            $metadata->setDescription($name);
        }

        if (trim($metadata->getDescription()) === '') {
            $metadata->setDescription($description);
        } elseif (! in_array($description, ['', $metadata->getDescription(), $metadata->getNotes()], true)) {
            $metadata->setNotes(ltrim($metadata->getNotes() . "\n" . $description));
        }
    }

    private function guessLimitForPauses(): void
    {
        $totalPoints = 0;
        $totalTime = 0;
        $numSegments = count($this->Xml->trkseg);

        for ($seg = 0; $seg < $numSegments; ++$seg) {
            $numPoints = count($this->Xml->trkseg[$seg]->trkpt);
            $totalPoints += $numPoints;
            $totalTime += strtotime((string) $this->Xml->trkseg[$seg]->trkpt[$numPoints - 1]->time) - strtotime((string) $this->Xml->trkseg[$seg]->trkpt[0]->time);
        }

        $this->LimitForPauses = (int) round(self::PAUSE_FACTOR_FROM_AVERAGE_INTERVAL * $totalTime / $totalPoints);
    }

    private function parseTrack(): void
    {
        $i = 0;
        $j = 0;
        $this->LastTimestamp = 0;
        $lookForPauses = $this->LookForPauses;

        foreach ($this->Xml->trkseg as $trackSegment) {
            foreach ($trackSegment->trkpt as $point) {
                if ($i > 0 && ! $lookForPauses) {
                    $this->LookForPauses = $j === 0;
                }

                $this->parseTrackPoint($point);

                ++$j;
            }

            ++$i;
            $j = 0;
        }

        $this->parseSpoQExtension();
    }

    private function parseTrackPoint(SimpleXMLElement $point): void
    {
        if ($this->LastTimestamp === 0) {
            $this->LastTimestamp = (int) strtotime((string) $point->time);
        }

        if (! empty($point['lat'])) {
            $lat = round((float) $point['lat'], 7);
            $lon = round((float) $point['lon'], 7);
        } elseif ($this->Container->ContinuousData->Latitude !== []) {
            $lat = array_last($this->Container->ContinuousData->Latitude);
            $lon = array_last($this->Container->ContinuousData->Longitude);
        } else {
            return;
        }

        $newTime = $this->getTimeOfPoint($point);

        if ($this->LookForPauses && $this->LimitForPauses > 0 && ($newTime - end($this->Container->ContinuousData->Time)) > $this->LimitForPauses) {
            $this->WasPaused = true;
            $this->PauseDuration += (int) ($newTime - end($this->Container->ContinuousData->Time));

            return;
        }

        $this->Container->ContinuousData->Time[] = $newTime;
        $this->Container->ContinuousData->Latitude[] = $lat;
        $this->Container->ContinuousData->Longitude[] = $lon;
        $this->Container->ContinuousData->Altitude[] = AltitudeConverter::toMeters((string) $point->ele);

        $this->parseExtensionValues($point);

        if ($this->WasPaused) {
            $num = count($this->Container->ContinuousData->Time);

            if ($num >= 2) {
                $pause = new Pause((int) $this->Container->ContinuousData->Time[$num - 2], $this->PauseDuration);

                if ($this->Container->ContinuousData->HeartRate !== []) {
                    $pause->setHeartRateDetails($this->Container->ContinuousData->HeartRate[$num - 2], $this->Container->ContinuousData->HeartRate[$num - 1]);
                }

                $this->Container->Pauses->add($pause);
            }

            $this->WasPaused = false;
            $this->PauseDuration = 0;
        }
    }

    private function getTimeOfPoint(SimpleXMLElement $point): int|float
    {
        $newTimestamp = (int) strtotime((string) $point->time);
        $timeToAdd = $newTimestamp - $this->LastTimestamp;
        $this->LastTimestamp = $newTimestamp;

        if ($this->Container->ContinuousData->Time !== []) {
            return end($this->Container->ContinuousData->Time) + $timeToAdd;
        }

        return $timeToAdd;
    }

    public function parseMetadata(SimpleXMLElement $metadata): void
    {
        if (isset($metadata->name)) {
            $this->Container->Metadata->setDescription((string) $metadata->name);
        }

        if (isset($metadata->desc)) {
            $this->Container->Metadata->setNotes((string) $metadata->desc);
        }
    }

    private function parseExtensionValues(SimpleXMLElement $point): void
    {
        $currentNum = count($this->Container->ContinuousData->Time);
        $bpm = null;
        $rpm = null;
        $temp = null;
        $altitude = null;

        if (isset($point->extensions)) {
            foreach ($this->getExtensionNodesOf($point->extensions) as $extensionNode) {
                if ($extensionNode instanceof SimpleXMLElement) {
                    if (isset($extensionNode->hr)) {
                        $bpm = (int) $extensionNode->hr;
                    }

                    if (isset($extensionNode->cad)) {
                        $rpm = (int) $extensionNode->cad;
                    } elseif (isset($extensionNode->cadence)) {
                        $rpm = (int) $extensionNode->cadence;
                    }

                    if (isset($extensionNode->temp)) {
                        $temp = (int) $extensionNode->temp;
                    } elseif (isset($extensionNode->atemp)) {
                        $temp = (int) $extensionNode->atemp;
                    }

                    if (isset($extensionNode->altitude)) {
                        $altitude = AltitudeConverter::toMeters((string) $extensionNode->altitude);
                    }
                }
            }
        }

        if ($bpm > 0) {
            $this->LastValidHeartRate = $bpm;
        }

        $this->Container->ContinuousData->HeartRate[] = $this->LastValidHeartRate;
        $this->Container->ContinuousData->Cadence[] = $rpm;
        $this->Container->ContinuousData->Temperature[] = $temp;

        if ($altitude !== null && $this->Container->ContinuousData->Altitude[$currentNum - 1] == 0) {
            $this->Container->ContinuousData->Altitude[$currentNum - 1] = $altitude;
        }
    }

    /**
     * @return SimpleXMLElement[]
     */
    private function getExtensionNodesOf(SimpleXMLElement $parentNode): array
    {
        $childNodes = [];

        foreach (['gpxtpx', 'ns3', 'ns2'] as $namespace) {
            if (
                $parentNode->children($namespace, true)
                    ->count() > 0
                && isset($parentNode->children($namespace, true)->TrackPointExtension)
                && count($parentNode->children($namespace, true)->TrackPointExtension) > 0
            ) {
                $childNodes[] = $parentNode->children($namespace, true)->TrackPointExtension->children($namespace, true);
            }
        }

        if ($parentNode->children('gpxdata', true)->count() > 0) {
            $childNodes[] = $parentNode->children('gpxdata', true);
        }

        return $childNodes;
    }

    private function parseSpoQExtension(): void
    {
        if ($this->ExtensionXml instanceof SimpleXMLElement && $this->ExtensionXml->children('st', true)->count() > 0) {
            $activity = $this->ExtensionXml->children('st', true)
                ->activity[0];

            if (isset($activity) && count($activity->children('st', true)) > 0) {
                $track = $activity->children('st', true)
                    ->heartRateTrack[0];

                if (isset($track)) {
                    $num = count($this->Container->ContinuousData->Time);
                    $i = 0;

                    foreach ($track->children('st', true)->heartRate as $heartRate) {
                        $attr = $heartRate->attributes();

                        if ($i < $num) {
                            $this->Container->ContinuousData->HeartRate[$i] = (int) $attr->bpm;
                            $i++;
                        }
                    }
                }
            }
        }
    }
}
