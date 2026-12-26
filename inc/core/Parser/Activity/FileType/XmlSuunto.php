<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use Runalyze\Parser\Activity\Common\AbstractSingleParser;
use Runalyze\Parser\Activity\Common\StrtotimeWithLocalTimezoneOffsetTrait;
use Runalyze\Parser\Common\FileContentAwareParserInterface;
use Runalyze\Parser\Common\NumericStringConverter;
use Runalyze\Parser\Common\XmlParserTrait;
use SimpleXMLElement;

class XmlSuunto extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use StrtotimeWithLocalTimezoneOffsetTrait;

    use XmlParserTrait {
        setFileContent as protected setFileContentInTrait;
    }

    /**
     * @var SimpleXMLElement
     */
    protected $Header;

    /**
     * @var float|null
     */
    protected $CurrentLatitude;

    /**
     * @var float|null
     */
    protected $CurrentLongitude;

    /**
     * @var int [s]
     */
    protected $CurrentTime = 0;

    /**
     * @var int [m]
     */
    protected $CurrentDistance = 0;

    /**
     * @var bool
     */
    protected $UseRRIntervalsForHeartRate = false;

    /**
     * @var int
     */
    protected $LastRRIndex = 0;

    /**
     * @var int
     */
    protected $CurrentRRIndex = -1;

    /**
     * @var float [s]
     */
    protected $RRSum = 0.0;

    /**
     * @var float [s]
     */
    protected $RRSumForNextSample = 0.0;

    /**
     * @var int
     */
    protected $NumRRIntervals = 0;

    /**
     * @throws UnsupportedFileException
     */
    public function setFileContent(string $content): void
    {
        $content = $this->removeBomFromFileContent($content);
        $this->assertSupportedXml($content);
        $this->setFileContentInTrait($this->addRootElement($content));
    }

    /**
     * @throws UnsupportedFileException
     */
    protected function addRootElement(string $fileContent): string
    {
        $declaration = '';

        if (str_starts_with($fileContent, '<?xml ') || str_starts_with($fileContent, "<?xml\t")
            || str_starts_with($fileContent, "<?xml\n") || str_starts_with($fileContent, "<?xml\r")) {
            $end = strpos($fileContent, '?>');

            if ($end === false) {
                throw new UnsupportedFileException('Invalid XML document.');
            }

            $declaration = substr($fileContent, 0, $end + 2);
            $fileContent = substr($fileContent, $end + 2);
        }

        return $declaration . '<root>' . $fileContent . '</root>';
    }

    public function parse(): void
    {
        $this->checkThatXmlIsValid();
        $this->setHeader();

        $this->readRRintervals();
        $this->parseGeneralValues();
        $this->parseOptionalValues();
        $this->parseSamples();
    }

    protected function checkThatXmlIsValid(): void
    {
        if (
            (! property_exists($this->Xml, 'header') && ! property_exists($this->Xml, 'Header'))
            || (! property_exists($this->Xml, 'Samples') && ! property_exists($this->Xml, 'samples'))
        ) {
            throw new UnsupportedFileException('Given XML object is not from Suunto. &lt;header&gt;- or &lt;Samples&gt;-tag could not be located.');
        }
    }

    protected function setHeader(): void
    {
        $this->Header = $this->Xml->header;
    }

    protected function readRRIntervals(): void
    {
        $this->Container->RRIntervals = $this->getRRIntervals();

        if ($this->Container->RRIntervals !== []) {
            $this->UseRRIntervalsForHeartRate = true;
            $this->NumRRIntervals = count($this->Container->RRIntervals);
        }
    }

    /**
     * @return list<float|int> [ms]
     */
    protected function getRRIntervals(): array
    {
        if (property_exists($this->Xml, 'R-R') && ! empty($this->Xml->{'R-R'}->Data)) {
            return array_values(array_filter(
                NumericStringConverter::toNumbers(explode(' ', (string) $this->Xml->{'R-R'}->Data)),
                static fn (float|int|null $interval): bool => $interval !== null
            ));
        }

        return [];
    }

    protected function parseGeneralValues(): void
    {
        $this->Container->Metadata->setCreator($this->getDeviceName(), 'Suunto');
        $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom((string) $this->Header->DateTime);

        if (! empty($this->Header->Activity)) {
            $this->Container->Metadata->setSportName((string) $this->Header->Activity);
        }
    }

    protected function getDeviceName(): string
    {
        if (property_exists($this->Xml, 'Device')) {
            return (string) $this->Xml->Device->Name;
        }

        return '';
    }

    protected function parseOptionalValues(): void
    {
        if (! empty($this->Header->Duration)) {
            $this->Container->ActivityData->Duration = (int) $this->Header->Duration;
        }

        if (! empty($this->Header->Distance)) {
            $this->Container->ActivityData->Distance = (int) $this->Header->Distance / 1000;
        }

        if (! empty($this->Header->Energy)) {
            $this->Container->ActivityData->EnergyConsumption = (int) round((int) $this->Header->Energy / 4184);
        }

        if (! empty($this->Header->PoolLength)) {
            $this->Container->ActivityData->PoolLength = (int) $this->Header->PoolLength;
        }

        if (! empty($this->Header->PeakTrainingEffect)) {
            $this->Container->FitDetails->TrainingEffect = (float) $this->Header->PeakTrainingEffect;
        }
    }

    protected function parseSamples(): void
    {
        if (! empty($this->Xml->Samples)) {
            $this->parseSamplesFrom($this->Xml->Samples->Sample);
        } elseif (! empty($this->Xml->samples)) {
            $this->parseSamplesFrom($this->Xml->samples->sample);
        }

        $altitudes = $this->Container->ContinuousData->Altitude;

        if ($altitudes !== [] && min($altitudes) > 0) {
            $this->Container->ContinuousData->IsAltitudeDataBarometric = true;
        }
    }

    protected function parseSamplesFrom(SimpleXMLElement $samples): void
    {
        $lastSample = null;

        foreach ($samples as $sample) {
            $this->parseSample($sample);
            $lastSample = $sample;
        }

        if ($lastSample instanceof SimpleXMLElement) {
            $this->readElapsedTimeFrom($lastSample);
        }
    }

    protected function readElapsedTimeFrom(SimpleXMLElement $sample): void
    {
        if (! empty($sample->UTC)) {
            $lastTimestamp = $this->strtotime((string) $sample->UTC);

            if ($lastTimestamp > $this->Container->Metadata->getTimestamp()) {
                $this->Container->ActivityData->ElapsedTime = $lastTimestamp - $this->Container->Metadata->getTimestamp();
            }
        }
    }

    protected function parseSample(SimpleXMLElement $sample): void
    {
        $this->addRoundIfAvailableFrom($sample);
        $this->readCurrentLocationFrom($sample);

        if ((string) $sample->SampleType === 'periodic') {
            $this->parsePeriodicSample($sample);
        }
    }

    protected function addRoundIfAvailableFrom(SimpleXMLElement $sample): void
    {
        if (! empty($sample->Events)) {
            if (! empty($sample->Events->Lap) && ! empty($sample->Events->Lap->Distance) && ! empty($sample->Events->Lap->Duration)) {
                $this->Container->Rounds->add(
                    new Round(
                        round((int) $sample->Events->Lap->Distance) / 1000,
                        (int) $sample->Events->Lap->Duration
                    )
                );
            }
        }
    }

    protected function readCurrentLocationFrom(SimpleXMLElement $sample): void
    {
        if (! empty($sample->Latitude) && ! empty($sample->Longitude)) {
            $this->CurrentLatitude = round((float) $sample->Latitude * 180 / M_PI, 7);
            $this->CurrentLongitude = round((float) $sample->Longitude * 180 / M_PI, 7);
        }
    }

    protected function parsePeriodicSample(SimpleXMLElement $sample): void
    {
        if (
            (! empty($sample->Distance) && (int) $sample->Distance <= $this->CurrentDistance)
            || (! empty($sample->Time) && (int) $sample->Time <= $this->CurrentTime)
        ) {
            return;
        }

        $this->CurrentDistance = (int) $sample->Distance;
        $this->CurrentTime = (int) $sample->Time;

        while ($this->RRSum < $this->CurrentTime && $this->CurrentRRIndex < $this->NumRRIntervals - 1) {
            $this->CurrentRRIndex++;
            $this->RRSumForNextSample += $this->Container->RRIntervals[$this->CurrentRRIndex] / 1000;
            $this->RRSum += $this->Container->RRIntervals[$this->CurrentRRIndex] / 1000;
        }

        $this->setContinuousDataFrom($sample);
    }

    protected function setContinuousDataFrom(SimpleXMLElement $sample): void
    {
        if (! empty($sample->HR)) {
            $hr = round(60 * (float) $sample->HR);
            $this->UseRRIntervalsForHeartRate = false;
        } elseif ($this->UseRRIntervalsForHeartRate) {
            if ($this->CurrentRRIndex >= $this->LastRRIndex) {
                $hr = round(60 / $this->RRSumForNextSample * ($this->CurrentRRIndex - $this->LastRRIndex + 1));

                $this->LastRRIndex = $this->CurrentRRIndex;
                $this->RRSumForNextSample = $this->Container->RRIntervals[$this->CurrentRRIndex] / 1000;
            } else {
                $hr = null;
            }
        } else {
            $hr = array_last($this->Container->ContinuousData->HeartRate);
        }

        $this->Container->ContinuousData->Time[] = $this->CurrentTime;
        $this->Container->ContinuousData->Distance[] = (float) $sample->Distance / 1000;
        $this->Container->ContinuousData->Latitude[] = $this->CurrentLatitude;
        $this->Container->ContinuousData->Longitude[] = $this->CurrentLongitude;
        $this->Container->ContinuousData->HeartRate[] = $hr;
        $this->Container->ContinuousData->Altitude[] = is_numeric((string) $sample->Altitude) ? (int) $sample->Altitude : array_last($this->Container->ContinuousData->Altitude);
        $this->Container->ContinuousData->Temperature[] = ! empty($sample->Temperature) ? round((float) $sample->Temperature - 273.15) : array_last($this->Container->ContinuousData->Temperature);
        $this->Container->ContinuousData->Cadence[] = ! empty($sample->Cadence) ? (float) $sample->Cadence * 60 : array_last($this->Container->ContinuousData->Cadence);
    }
}
