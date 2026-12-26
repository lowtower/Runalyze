<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use Runalyze\Parser\Activity\Common\AbstractSingleParser;
use SimpleXMLElement;

class TcxCourse extends AbstractSingleParser
{
    protected \SimpleXMLElement $Xml;

    public function __construct(SimpleXMLElement $activity)
    {
        parent::__construct();

        $this->checkThatActivityXmlIsValid($activity);

        $this->Xml = $activity;
    }

    protected function checkThatActivityXmlIsValid(SimpleXMLElement $xml): void
    {
        if (! property_exists($xml, 'Track')) {
            throw new UnsupportedFileException('Given XML object is not a valid tcx activity. &lt;Track&gt;-tag could not be located.');
        }
    }

    public function parse(): void
    {
        foreach ($this->Xml->Track as $track) {
            foreach ($track->Trackpoint as $TP) {
                $this->parseTrackpoint($TP);
            }
        }
    }

    protected function parseTrackpoint(SimpleXMLElement &$trackPoint): void
    {
        if (! empty($trackPoint->Position)) {
            $this->Container->ContinuousData->Latitude[] = (float) $trackPoint->Position->LatitudeDegrees;
            $this->Container->ContinuousData->Longitude[] = (float) $trackPoint->Position->LongitudeDegrees;
        } elseif ($this->Container->ContinuousData->Latitude !== []) {
            $this->Container->ContinuousData->Latitude[] = array_last($this->Container->ContinuousData->Latitude);
            $this->Container->ContinuousData->Longitude[] = array_last($this->Container->ContinuousData->Longitude);
        } else {
            $this->Container->ContinuousData->Latitude[] = 0;
            $this->Container->ContinuousData->Longitude[] = 0;
        }

        $this->Container->ContinuousData->Distance[] = (float) $trackPoint->DistanceMeters / 1000;
        $this->Container->ContinuousData->Altitude[] = is_numeric((string) $trackPoint->AltitudeMeters) ? (int) $trackPoint->AltitudeMeters : null;
    }
}
