<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use SimpleXMLElement;

final class TcxActivityRuntastic extends TcxActivity
{
    /**
     * @var int [bpm]
     */
    private int $LastValidHR = 0;

    protected function parseGeneralValues(): void
    {
        parent::parseGeneralValues();

        $this->Container->ActivityData->Duration = (int) $this->Xml->Lap->TotalTimeSeconds;
    }

    protected function parseTrackpoint(SimpleXMLElement &$trackPoint): void
    {
        if ($this->DistancesAreEmpty) {
            $trackPoint->addChild('DistanceMeters', (string) (1000 * $this->distanceToTrackpoint($trackPoint)));
        }

        if (! empty($trackPoint->HeartRateBpm)) {
            $this->LastValidHR = (int) round((float) $trackPoint->HeartRateBpm->Value);
        }

        $this->Container->ContinuousData->Time[] = $this->strtotime((string) $trackPoint->Time) - $this->Container->Metadata->getTimestamp();
        $this->Container->ContinuousData->Distance[] = (float) $trackPoint->DistanceMeters / 1000;
        $this->Container->ContinuousData->Altitude[] = is_numeric((string) $trackPoint->AltitudeMeters) ? (int) $trackPoint->AltitudeMeters : null;
        $this->Container->ContinuousData->HeartRate[] = $this->LastValidHR;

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

        $this->parseExtensionValues($trackPoint);
    }
}
