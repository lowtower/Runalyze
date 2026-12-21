<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Activity\Duration;
use Runalyze\Parser\Activity\Common\AbstractSingleParser;
use Runalyze\Parser\Activity\Common\Data\Round\Round;
use Runalyze\Parser\Common\FileContentAwareParserInterface;
use Runalyze\Parser\Common\FileContentAwareParserTrait;

class Hrm extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    /**
     * @var int data of 'Interval' for rr-data
     */
    public const int RR_DATA_INTERVAL = 238;

    /**
     * @var string|bool
     */
    protected $CurrentLine = false;

    protected string $CurrentHeader = '';

    /**
     * @var float [s]
     */
    protected float $TotalSplitsTime = 0.0;

    protected bool $RecordsAltitude = true;

    /**
     * @var bool uses imperial units (miles, mp/h, ft)
     */
    protected bool $UsesImperialUnits = false;

    /**
     * @var float factor to transform km/h or mph to s/km
     */
    protected float $PaceFactor = 3600.0;

    /**
     * @var float factor to transform m or ft to m
     */
    protected float $DistanceFactor = 1.0;

    /**
     * @var int [s]
     */
    protected int $RecordingInterval = 1;

    /**
     * @var float [s]
     */
    protected float $TotalTime = 0.0;

    public function parse(): void
    {
        $this->CurrentLine = strtok($this->FileContent, "\r\n");

        while ($this->CurrentLine !== false) {
            if ($this->CurrentLine[0] == '[') {
                $this->CurrentHeader = substr($this->CurrentLine, 1, -1);
            } else {
                $this->parseLine();
            }

            $this->CurrentLine = strtok("\r\n");
        }
    }

    protected function parseLine(): void
    {
        switch ($this->CurrentHeader) {
            case 'Params':
                $this->readParam();
                break;
            case 'IntTimes':
                $this->readLap();
                break;
            case 'HRData':
                $this->readHeartRateData();
                break;
        }
    }

    protected function readParam(): void
    {
        if (str_starts_with($this->CurrentLine, 'Date')) {
            $this->Container->Metadata->setTimestampAndTimezoneOffsetFrom(substr($this->CurrentLine, 5) . ' 00:00');
        } elseif (str_starts_with($this->CurrentLine, 'StartTime')) {
            $this->Container->Metadata->setTimestamp(
                $this->Container->Metadata->getTimestamp() + (int) (new Duration(substr($this->CurrentLine, 10))->seconds()),
                $this->Container->Metadata->getTimezoneOffset()
            );
        } elseif (str_starts_with($this->CurrentLine, 'Length')) {
            $this->Container->ActivityData->Duration = (new Duration(substr($this->CurrentLine, 7))->seconds());
        } elseif (str_starts_with($this->CurrentLine, 'Interval')) {
            $this->RecordingInterval = (int) trim(substr($this->CurrentLine, 9));
        } elseif (str_starts_with($this->CurrentLine, 'Mode')) {
            $this->RecordsAltitude = (substr($this->CurrentLine, 5, 1) === '1');
            $this->UsesImperialUnits = (substr($this->CurrentLine, 7, 1) === '1');

            if ($this->UsesImperialUnits) {
                $this->setImperialFactors();
            }
        } elseif (str_starts_with($this->CurrentLine, 'SMode')) {
            $this->RecordsAltitude = (substr($this->CurrentLine, 8, 1) === '1');
            $this->UsesImperialUnits = (substr($this->CurrentLine, 13, 1) === '1');

            if ($this->UsesImperialUnits) {
                $this->setImperialFactors();
            }
        }
    }

    protected function setImperialFactors(): void
    {
        $this->PaceFactor = 3600.0 / 1.609344;
        $this->DistanceFactor = 0.305;
    }

    protected function readLap(): void
    {
        if (strpos($this->CurrentLine, ':')) {
            $time = new Duration(substr($this->CurrentLine, 0, 10));

            $this->Container->Rounds->add(new Round(0.0, $time->seconds() - $this->TotalSplitsTime));
            $this->TotalSplitsTime = $time->seconds();
        }
    }

    protected function readHeartRateData(): void
    {
        $values = preg_split('/[\s]+/', $this->CurrentLine);

        if ($this->RecordingInterval === self::RR_DATA_INTERVAL) {
            $rr = (int) trim($values[0]);

            if ($rr <= 0) {
                return;
            }

            $this->TotalTime += $rr / 1000;

            $this->Container->ContinuousData->Time[] = round($this->TotalTime);
            $this->Container->ContinuousData->HeartRate[] = (int) round(60000 / $rr);
            $this->Container->RRIntervals[] = $rr;
        } else {
            $this->TotalTime += $this->RecordingInterval;

            $this->Container->ContinuousData->Time[] = $this->TotalTime;
            $this->Container->ContinuousData->HeartRate[] = (int) trim($values[0]);

            $pace = isset($values[1]) && (int) trim($values[1]) > 0 ? round($this->PaceFactor / ((int) trim($values[1]) / 10)) : 0.0;
            $dist = $pace > 0 ? $this->RecordingInterval / $pace : 0.0;

            $this->Container->ContinuousData->Distance[] = $this->Container->ContinuousData->Distance === [] ? $dist : $dist + end($this->Container->ContinuousData->Distance);

            if (count($values) > 3) {
                $this->Container->ContinuousData->Cadence[] = isset($values[2]) ? (int) trim($values[2]) : null;
                $this->Container->ContinuousData->Altitude[] = isset($values[3]) ? round((int) trim($values[3]) * $this->DistanceFactor) : null;
                $this->Container->ContinuousData->Power[] = isset($values[4]) ? (int) trim($values[4]) : null;
            } elseif ($this->RecordsAltitude) {
                $this->Container->ContinuousData->Altitude[] = isset($values[2]) ? round((int) trim($values[2]) * $this->DistanceFactor) : null;
            } else {
                $this->Container->ContinuousData->Cadence[] = isset($values[2]) ? (int) trim($values[2]) : null;
            }
        }
    }
}
