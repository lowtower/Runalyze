<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Parser\Activity\Common\AbstractSingleParser;
use Runalyze\Parser\Common\FileContentAwareParserInterface;
use Runalyze\Parser\Common\FileContentAwareParserTrait;
use Runalyze\Parser\Common\NumericStringConverter;

class CsvEpson extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    protected string $CurrentHeader = '';

    /**
     * @var array<int, int|string|false>
     */
    protected array $TmpData = [];

    protected string $GraphKey = '';

    protected string $GraphString = '';

    public function parse(): void
    {
        $line = strtok($this->FileContent, "\n");

        while ($line !== false) {
            $line = trim($line);

            if (str_starts_with($line, '[')) {
                $this->CurrentHeader = substr($line, 1, -1);
                $this->TmpData = [];
            } else {
                $this->parseLine($line);
            }

            $line = strtok("\n");
        }

        $this->finishGpsData();
        $this->adjustArraySizes();
    }

    protected function parseLine(string $line): void
    {
        switch ($this->CurrentHeader) {
            case 'TrainingResult':
                $this->readTrainingResult($line);
                break;

            case 'TrainingData':
                $this->readTrainingData($line);
                break;

            case 'GraphData':
                $this->readGraphData($line);
                break;

            case 'GPSData':
                $this->readGPSData($line);
                break;

            case 'LapData':
                $this->readLapData($line);
                break;

            case 'TrainingSettingData':
                break;
        }
    }

    protected function readTrainingResult(string $line): void
    {
        if (str_starts_with($line, 'TrainingName,')) {
            $this->Container->Metadata->setDescription(substr($line, 13));
        } elseif (str_starts_with($line, 'Memo,')) {
            $this->Container->Metadata->setNotes(substr($line, 5));
        } elseif (str_starts_with($line, 'TrainingKindId,')) {
            $this->TmpData = explode(',', $line);
        } elseif ($this->TmpData !== []) {
            $values = explode(',', $line);
            $startDay = '';
            $startTime = '';

            if (count($values) === count($this->TmpData)) {
                foreach ($this->TmpData as $i => $label) {
                    if ($values[$i] !== '') {
                        switch ($label) {
                            case 'StartDay':
                                $startDay = $values[$i];
                                break;

                            case 'StartTime':
                                $startTime = $values[$i];
                                break;

                            case 'TrainingTime':
                                $this->Container->ActivityData->Duration = (int) $values[$i];
                                break;

                            case 'Distance':
                                $this->Container->ActivityData->Distance = (float) $values[$i] / 1000;
                                break;

                            case 'Temperature':
                                $this->Container->WeatherData->Temperature = (float) $values[$i];
                                break;
                        }
                    }
                }

                $this->TmpData = [];
            }

            $timestamp = (int) strtotime($startDay . ' ' . $startTime . ' UTC');

            $this->Container->Metadata->setTimestamp(
                $timestamp,
                (int) round(($timestamp - (int) strtotime($startDay . ' ' . $startTime)) / 60)
            );
        }
    }

    protected function readTrainingData(string $line): void
    {
        if ($this->TmpData === []) {
            $this->TmpData = explode(',', $line);
        } else {
            $values = explode(',', $line);

            foreach ($this->TmpData as $i => $label) {
                if ($label === 'Calorie') {
                    $this->Container->ActivityData->EnergyConsumption = (int) $values[$i];
                }
            }

            $this->TmpData = [];
        }
    }

    protected function readGpsData(string $line): void
    {
        $parts = explode(',', $line);

        if (count($parts) === 2) {
            $this->finishGpsData();

            $this->GraphKey = $parts[0];
            $this->GraphString = $parts[1];
        } else {
            $this->GraphString .= $parts[0];
        }
    }

    protected function finishGpsData(): void
    {
        if (empty($this->GraphString)) {
            return;
        }

        $values = explode(';', $this->GraphString);

        switch ($this->GraphKey) {
            case 'GpsTime':
                $this->Container->ContinuousData->Time = array_map(function ($value): float {
                    $parts = explode(':', $value);
                    return 3600 * (float) $parts[0] + 60 * (float) $parts[1] + (float) $parts[2];
                }, $values);
                break;

            case 'GpsLatitude':
                $this->Container->ContinuousData->Latitude = array_map(fn ($value): float => (float) $value / 1000000, $values);
                break;

            case 'GpsLongitude':
                $this->Container->ContinuousData->Longitude = array_map(fn ($value): float => (float) $value / 1000000, $values);
                break;
        }

        $this->GraphKey = '';
        $this->GraphString = '';
    }

    protected function readGraphData(string $line): void
    {
        $values = explode(',', $line);
        $label = array_shift($values);

        switch ($label) {
            case 'GraphAltitude':
                $this->Container->ContinuousData->Altitude = NumericStringConverter::toNumbers($values);
                break;

            case 'GraphPitch':
                $this->Container->ContinuousData->Cadence = array_map(fn (string $value): float => round((float) $value / 2), $values);
                break;

            case 'GraphDistance':
                $this->Container->ContinuousData->Distance = array_map(fn (string $value): float => (float) $value / 1000, $values);
                break;

            case 'HeartRate':
                $this->Container->ContinuousData->HeartRate = NumericStringConverter::toNumbers($values);
                break;
        }
    }

    protected function readLapData(string $line): void
    {
        if ($this->TmpData === []) {
            $this->TmpData = [false, false];
            $labels = explode(',', $line);

            foreach ($labels as $i => $label) {
                if ($label === 'LapTime') {
                    $this->TmpData[0] = $i;
                } elseif ($label === 'LapDistance') {
                    $this->TmpData[1] = $i;
                }
            }
        } elseif ($this->TmpData[0] !== false && $this->TmpData[1] !== false) {
            $values = explode(',', $line);

            $this->Container->Rounds->add(
                new Round((float) $values[(int) $this->TmpData[1]] / 1000, (float) $values[(int) $this->TmpData[0]])
            );
        }
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1575
     */
    protected function adjustArraySizes(): void
    {
        $sizeTimeData = count($this->Container->ContinuousData->Time);

        if ($sizeTimeData > 0) {
            $keysToAdjust = $this->gpsKeysThatExceed($sizeTimeData);
            $newArrays = $this->createNewArraysFor($keysToAdjust);

            foreach ($this->Container->ContinuousData->Time as $sec) {
                foreach ($keysToAdjust as $key) {
                    $newArrays[$key][] = $this->Container->ContinuousData->{$key}[$sec] ?? 0;
                }
            }

            $this->useNewArrays($newArrays);
        }
    }

    /**
     * @return list<string>
     */
    protected function gpsKeysThatExceed(int $limit): array
    {
        $keys = [];

        foreach ($this->Container->ContinuousData->getPropertyNamesOfArrays() as $key) {
            $num = count($this->Container->ContinuousData->{$key});

            if ($num > $limit) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param array<int, string> $keys
     * @return array<string, array{}>
     */
    protected function createNewArraysFor(array $keys): array
    {
        $newArrays = [];

        foreach ($keys as $key) {
            $newArrays[$key] = [];
        }

        return $newArrays;
    }

    /**
     * @param array<string, array<int, float|int|numeric-string|null>> $newArrays
     */
    protected function useNewArrays(array $newArrays): void
    {
        foreach ($newArrays as $key => $data) {
            $this->Container->ContinuousData->{$key} = $data;
        }
    }
}
