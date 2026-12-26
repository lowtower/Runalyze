<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class KmlExtended extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    /**
     * @var int [s]
     */
    private int $PauseInSeconds = 0;

    private int $PauseIndex = 0;

    /**
     * @var int[]
     */
    private array $PauseTimes = [];

    /**
     * @var string[]|bool[]
     */
    private array $ResumeTimes = [];

    /**
     * @throws UnsupportedFileException if the track has no timestamps
     */
    public function parse(): void
    {
        $startTime = $this->getStartTime();

        $this->preparePauses();
        $this->parseCoordinates();
        $this->parseTimeSteps($startTime);
        $this->parseExtendedData();
        $this->Container->Metadata->interpretTimestampAsServerTime($startTime);
    }

    /**
     * @throws UnsupportedFileException if the track has no timestamps
     */
    private function getStartTime(): int
    {
        $when = $this->Xml->xpath('//when') ?: [];

        if ($when === []) {
            throw new UnsupportedFileException('Kml track does not contain any timestamps. &lt;when&gt;-tag could not be located.');
        }

        return (int) strtotime((string) $when[0]);
    }

    private function parseCoordinates(): void
    {
        foreach ($this->Xml->xpath('//gx:coord') ?: [] as $coord) {
            $parts = explode(' ', (string) $coord);
            $num = count($parts);

            if (($num === 3 || $num === 2) && ($parts[0] != 0.0 || $parts[1] != 0.0)) {
                $this->Container->ContinuousData->Latitude[] = NumericStringConverter::toNumber($parts[1]);
                $this->Container->ContinuousData->Longitude[] = NumericStringConverter::toNumber($parts[0]);
                $this->Container->ContinuousData->Altitude[] = ($num > 2) ? NumericStringConverter::toNumber($parts[2]) : null;
            }
        }
    }

    private function parseTimeSteps(int $startTime): void
    {
        $DstCorrector = date('I') - date('I', $startTime);

        foreach ($this->Xml->xpath('//when') ?: [] as $step) {
            $time = (int) strtotime((string) $step);

            if ($this->hasMorePauses()) {
                $currentTime = date('H:i:s', $time + $DstCorrector * 3600);

                if ($currentTime == $this->ResumeTimes[$this->PauseIndex]) {
                    $this->Container->Pauses->add(new Pause(
                        (int) end($this->Container->ContinuousData->Time),
                        $this->PauseTimes[$this->PauseIndex]
                    ));

                    $this->PauseInSeconds += $this->PauseTimes[$this->PauseIndex];
                    $this->PauseIndex++;
                }
            }

            $this->Container->ContinuousData->Time[] = $time - $startTime - $this->PauseInSeconds;
        }
    }

    private function parseExtendedData(): void
    {
        foreach ($this->Xml->xpath('//gx:SimpleArrayData') ?: [] as $array) {
            $values = $array->xpath('gx:value') ?: [];

            switch (strtolower((string) $array['name'])) {
                case 'calories':
                    $this->parseExtendedCalories($values);
                    break;
                case 'distance':
                    $this->parseExtendedDistance($values);
                    break;
                case 'heartrate':
                    $this->parseExtendedHeartRate($values);
                    break;
                case 'power':
                    $this->parseExtendedPower($values);
                    break;
                case 'cadence':
                    $this->parseExtendedCadence($values);
                    break;
                case 'temperature':
                    $this->parseExtendedTemperature($values);
                    break;
            }
        }
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedCalories(array $values): void
    {
        $kcal = array_pop($values);

        $this->Container->ActivityData->EnergyConsumption = (int) $kcal;
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedDistance(array $values): void
    {
        foreach ($values as $value) {
            $this->Container->ContinuousData->Distance[] = (float) $value / 1000;
        }
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedHeartRate(array $values): void
    {
        foreach ($values as $value) {
            $this->Container->ContinuousData->HeartRate[] = (int) $value;
        }
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedPower(array $values): void
    {
        foreach ($values as $value) {
            $this->Container->ContinuousData->Power[] = (int) $value;
        }
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedCadence(array $values): void
    {
        foreach ($values as $value) {
            $this->Container->ContinuousData->Cadence[] = (int) $value;
        }
    }

    /**
     * @param array<int, SimpleXMLElement> $values
     */
    private function parseExtendedTemperature(array $values): void
    {
        foreach ($values as $value) {
            $this->Container->ContinuousData->Temperature[] = (int) $value;
        }
    }

    private function preparePauses(): void
    {
        $start = 0;

        foreach ($this->Xml->Document->Folder as $folder) {
            if ($folder['id'] == 'pause_resume') {
                foreach ($folder->Placemark as $mark) {
                    if ($mark->styleUrl == '#pause') {
                        $start = (int) strtotime($mark->description . 'Z');
                    } elseif ($mark->styleUrl == '#resume') {
                        $end = (int) strtotime($mark->description . 'Z');

                        $this->ResumeTimes[] = date('H:i:s', $end);
                        // The pause may cross midnight, but only the time of day is known.
                        $this->PauseTimes[] = ($end - $start + 86400) % 86400;
                    }
                }
            }
        }
    }

    private function hasMorePauses(): bool
    {
        return $this->PauseIndex < count($this->PauseTimes);
    }
}
