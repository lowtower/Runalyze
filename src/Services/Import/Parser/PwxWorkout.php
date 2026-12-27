<?php

namespace App\Services\Import\Parser;

use App\Component\Activity\Pause\Pause;
use App\Component\Activity\Round\Round;
use App\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class PwxWorkout extends AbstractSingleParser
{
    private readonly SimpleXMLElement $Xml;

    public function __construct(SimpleXMLElement $workout)
    {
        parent::__construct();

        $this->checkThatActivityXmlIsValid($workout);

        $this->Xml = $workout;
    }

    private function checkThatActivityXmlIsValid(SimpleXMLElement $workout): void
    {
        if (! property_exists($workout, 'device') || ! property_exists($workout, 'sample')) {
            throw new UnsupportedFileException('Given XML object is not from Peaksware/Trainingpeaks. &lt;device&gt;- or &lt;sample&gt;-tag could not be located.');
        }
    }

    public function parse(): void
    {
        $this->parseGeneralValues();
        $this->parseLaps();
        $this->parseLogEntries();
        $this->parseEvents();
    }

    /**
     * "Time zones that aren't specified are considered undetermined."
     * That means: If the time string has no appendix (no '+01:00' and no 'Z'),
     * the offset must be treated as unknown (to prevent a timestamp change due to a coordinate-based time zone).
     *
     * @see http://books.xmlschemata.org/relaxng/ch19-77049.html
     */
    private function parseGeneralValues(): void
    {
        $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom((string) $this->Xml->time);

        if (strlen((string) $this->Xml->time) === 19) {
            $this->Container->Metadata->setTimezoneOffset(null);
        }

        if (! empty($this->Xml->sportType)) {
            $this->Container->Metadata->setSportName((string) $this->Xml->sportType);
        }

        if (! empty($this->Xml->device)) {
            $string = $this->Xml->device->make . ', ' . ($this->Xml->device->model);

            $this->Container->Metadata->setCreator('', $string . ' (' . ($this->Xml->device['id']) . ')');
        }

        $title = trim((string) $this->Xml->title);
        $comment = (string) $this->Xml->cmt;

        if ($title !== '') {
            $this->Container->Metadata->setDescription($title);
            $this->Container->Metadata->setNotes($comment);
        } else {
            $this->Container->Metadata->setDescription($comment);
        }
    }

    private function parseLaps(): void
    {
        if (! empty($this->Xml->segment)) {
            foreach ($this->Xml->segment as $segment) {
                foreach ($segment->summarydata as $lap) {
                    $this->parseLap($lap);
                }
            }
        }
    }

    private function parseLap(SimpleXMLElement $lap): void
    {
        if (! empty($lap->Calories)) {
            $this->Container->ActivityData->EnergyConsumption += (int) $lap->Calories;
        }

        $this->Container->Rounds->add(new Round(
            round((int) $lap->dist) / 1000,
            round((float) $lap->duration)
        ));
    }

    private function parseLogEntries(): void
    {
        foreach ($this->Xml->sample as $log) {
            $this->parseLogEntry($log);
        }
    }

    private function parseLogEntry(SimpleXMLElement $log): void
    {
        if ((int) $log->timeoffset === 0 || (empty($log->dist) && (empty($log->lat) || empty($log->lon)))) {
            return;
        }

        $this->Container->ContinuousData->Time[] = (int) $log->timeoffset;
        $this->Container->ContinuousData->Latitude[] = (! empty($log->lat)) ? (float) $log->lat : null;
        $this->Container->ContinuousData->Longitude[] = (! empty($log->lon)) ? (float) $log->lon : null;
        $this->Container->ContinuousData->Altitude[] = empty($log->alt) ? null : AltitudeConverter::toMeters((string) $log->alt);
        $this->Container->ContinuousData->HeartRate[] = (! empty($log->hr)) ? round((int) $log->hr) : null;
        $this->Container->ContinuousData->Distance[] = (! empty($log->dist)) ? (float) $log->dist / 1000 : null;
        $this->Container->ContinuousData->Cadence[] = (! empty($log->cad)) ? (int) $log->cad : null;
        $this->Container->ContinuousData->Temperature[] = is_numeric((string) $log->temp) ? round((int) $log->temp) : null;
        $this->Container->ContinuousData->Power[] = (! empty($log->pwr)) ? round((int) $log->pwr) : null;
    }

    private function parseEvents(): void
    {
        $isStopped = false;
        $stopOffset = false;

        foreach ($this->Xml->event as $event) {
            if ((string) $event->type === 'Starting' && $isStopped && $stopOffset !== false) {
                $this->Container->PausesToApply->add(new Pause(
                    $stopOffset,
                    (int) $event->timeoffset - $stopOffset
                ));

                $isStopped = false;
                $stopOffset = false;
            } elseif ((string) $event->type === 'Stopping') {
                $isStopped = true;
                $stopOffset = (int) $event->timeoffset;
            }
        }
    }
}
