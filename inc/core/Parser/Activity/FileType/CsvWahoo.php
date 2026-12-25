<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Import\Exception\UnsupportedFileException;
use Runalyze\Parser\Activity\Common\AbstractSingleParser;
use Runalyze\Parser\Activity\Common\Data\Pause\Pause;
use Runalyze\Parser\Activity\Common\Data\Round\Round;
use Runalyze\Parser\Common\FileContentAwareParserInterface;
use Runalyze\Parser\Common\FileContentAwareParserTrait;

class CsvWahoo extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    /**
     * @var string first column label of current block
     */
    protected $CurrentBlock = '';

    /**
     * @var array<string, int> column labels for current block
     */
    protected $CurrentHeader = [];

    /**
     * @var array<int, string> values in current row
     */
    protected $Row = [];

    /**
     * @var list<array{float|int, int}> [[dist, duration], ...]
     */
    protected $TempSplits = [];

    /**
     * @var int [s]
     */
    protected $PauseTime = 0;

    /**
     * @var int [s]
     */
    protected $PauseStart = 0;

    /**
     * @var bool
     */
    protected $IsPaused = false;

    public function parse(): void
    {
        $line = strtok($this->FileContent, "\n");

        while ($line !== false) {
            $this->parseLine(trim($line));
            $line = strtok("\n");
        }

        $this->setSplits();
    }

    /**
     * @param string $line
     */
    protected function parseLine($line): void
    {
        $this->Row = explode(',', $line);

        if (in_array($this->Row[0], ['Device', 'interval', 'time'], true)) {
            $this->setHeader($this->Row);
        } else {
            switch ($this->CurrentBlock) {
                case 'Device':
                    $this->parseDeviceLine();
                    break;
                case 'interval':
                    $this->parseIntervalLine();
                    break;
                case 'time':
                    $this->parseTrackLine();
                    break;
                default:
                    return;
            }
        }
    }

    protected function clearHeader(): void
    {
        $this->CurrentBlock = '';
        $this->CurrentHeader = [];
    }

    /**
     * @param array<int, mixed> $columnLabels
     *
     * @throws UnsupportedFileException
     */
    protected function setHeader(array $columnLabels): void
    {
        $this->CurrentBlock = $columnLabels[0];
        $this->CurrentHeader = array_flip($columnLabels);

        if ($this->CurrentBlock == 'interval') {
            if (! isset($this->CurrentHeader['runningtime'])) {
                throw new UnsupportedFileException("'interval' rows must specify at least 'runningtime'.");
            }
        } elseif ($this->CurrentBlock == 'time') {
            if (! isset($this->CurrentHeader['paused'])) {
                throw new UnsupportedFileException("'time' rows must specify at least 'paused'.");
            }
        }
    }

    protected function parseDeviceLine(): void
    {
        if (
            $this->Row[0] == 'Year'
            && $this->Row[2] == 'Month'
            && $this->Row[4] == 'Day'
            && $this->Row[6] == 'Hour'
            && $this->Row[8] == 'Minute'
            && $this->Row[10] == 'Second'
        ) {
            $this->Container->Metadata->interpretTimestampAsServerTime(
                (int) mktime(
                    (int) $this->Row[7],
                    (int) $this->Row[9],
                    (int) $this->Row[11],
                    (int) $this->Row[3],
                    (int) $this->Row[5],
                    (int) $this->Row[1]
                )
            );
        }
    }

    protected function parseIntervalLine(): void
    {
        if (count($this->TempSplits) < (int) $this->Row[0]) {
            $this->TempSplits[] = [
                $this->currentValue(['gpsdist', 'wheeldist', 'stridedist', 'manualdist']) / 1000,
                (int) $this->Row[$this->CurrentHeader['runningtime']],
            ];
        }
    }

    protected function setSplits(): void
    {
        foreach ($this->TempSplits as $split) {
            $this->Container->Rounds->add(new Round($split[0], $split[1]));
        }
    }

    protected function parseTrackLine(): void
    {
        if (! $this->IsPaused) {
            if ($this->Row[$this->CurrentHeader['paused']] == '1') {
                $this->startNewPause();
            } else {
                $this->parseActiveTrackLine();
            }
        } else {
            if ($this->Row[$this->CurrentHeader['paused']] == '0') {
                $this->finishCurrentPause();
                $this->parseActiveTrackLine();
            }
        }
    }

    protected function parseActiveTrackLine(): void
    {
        // Wahoo writes 0 if there is no temperature sensor.
        $temperature = $this->currentValue(['disp_temperature']);

        $this->Container->ContinuousData->Time[] = (int) $this->Row[0] - $this->PauseTime;
        $this->Container->ContinuousData->Distance[] = $this->currentValue(['gps_dist', 'manual_dist', 'pwr_accdist', 'spd_accdist', 'fp_accdist']) / 1000;
        $this->Container->ContinuousData->Latitude[] = $this->currentValue(['gps_lat']);
        $this->Container->ContinuousData->Longitude[] = $this->currentValue(['gps_lon']);
        $this->Container->ContinuousData->Altitude[] = (int) $this->currentValue(['disp_altitude', 'gps_altitude']);
        $this->Container->ContinuousData->HeartRate[] = (int) $this->currentValue(['hr_heartrate']);
        $this->Container->ContinuousData->Power[] = (int) $this->currentValue(['pwr_instpwr']);
        $this->Container->ContinuousData->Cadence[] = (int) ($this->currentValue(['cad_cadence', 'ma_cadence', 'pwr_cadence']) / 2); // stored in [spm]
        $this->Container->ContinuousData->GroundContactTime[] = (int) ($this->currentValue(['ma_gct']) * 1000); // stored in [s]
        $this->Container->ContinuousData->VerticalOscillation[] = (int) ($this->currentValue(['ma_vertosc']) * 1000); // stored in [m]
        $this->Container->ContinuousData->Temperature[] = $temperature === 0.0 ? null : (int) $temperature;
    }

    protected function startNewPause(): void
    {
        if ($this->Container->ContinuousData->Time !== []) {
            $this->IsPaused = true;
            $this->PauseStart = (int) $this->Row[0];
        }
    }

    protected function finishCurrentPause(): void
    {
        if ($this->Container->ContinuousData->Time !== []) {
            $lastTime = (int) end($this->Container->ContinuousData->Time);
            $pause = new Pause($lastTime, (int) $this->Row[0] - $this->PauseStart);
            $pause->setHeartRateDetails(array_last($this->Container->ContinuousData->HeartRate), isset($this->Row[$this->CurrentHeader['hr_heartrate']]) ? (int) $this->Row[$this->CurrentHeader['hr_heartrate']] : 0);

            $this->IsPaused = false;
            $this->PauseTime += (int) $this->Row[0] - $this->PauseStart;
            $this->Container->Pauses->add($pause);
        }
    }

    /**
     * Get current value that may come from different rows.
     * Distance for example can come from 'gpsdist' or 'manualdist'.
     *
     * @param string[] $possibleColumns ordered column names to look for
     * @return float 0.0 is returned if no column could be found
     */
    protected function currentValue(array $possibleColumns): float
    {
        foreach ($possibleColumns as $columnName) {
            if (isset($this->CurrentHeader[$columnName]) && (float) $this->Row[$this->CurrentHeader[$columnName]] !== 0.0) {
                return (float) $this->Row[$this->CurrentHeader[$columnName]];
            }
        }

        return 0.0;
    }
}
