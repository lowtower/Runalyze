<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class XmlPolarExercise extends AbstractSingleParser
{
    private readonly SimpleXMLElement $Xml;

    public function __construct(SimpleXMLElement $exercise)
    {
        parent::__construct();

        $this->checkThatActivityXmlIsValid($exercise);

        $this->Xml = $exercise;
    }

    private function checkThatActivityXmlIsValid(SimpleXMLElement $exercise): void
    {
        if (empty($exercise->result)) {
            throw new UnsupportedFileException('Given XML object is not from Polar. &lt;result&gt;-tag could not be located.');
        }
    }

    public function parse(): void
    {
        $this->parseGeneralValues();
        $this->parseOptionalValues();
        $this->parseLaps();
        $this->parseSamples();
    }

    private function parseGeneralValues(): void
    {
        $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom((string) $this->Xml->time);
    }

    private function parseOptionalValues(): void
    {
        if (isset($this->Xml->result->distance)) {
            $this->Container->ActivityData->Distance = (float) $this->Xml->result->distance / 1000;
        }

        if (isset($this->Xml->result->duration)) {
            $this->Container->ActivityData->Duration = $this->stringToDuration((string) $this->Xml->result->duration);
        }

        if (isset($this->Xml->result->calories)) {
            $this->Container->ActivityData->EnergyConsumption = (int) $this->Xml->result->calories;
        }

        if (isset($this->Xml->result->{'heart-rate'})) {
            $this->Container->ActivityData->AvgHeartRate = (int) $this->Xml->result->{'heart-rate'}->average;
            $this->Container->ActivityData->MaxHeartRate = (int) $this->Xml->result->{'heart-rate'}->maximum;
        }

        if (isset($this->Xml->note)) {
            $this->Container->Metadata->setNotes((string) $this->Xml->note);
        }

        if (isset($this->Xml->name)) {
            $this->Container->Metadata->setDescription((string) $this->Xml->name);
        }
    }

    private function parseLaps(): void
    {
        if (isset($this->Xml->result->laps)) {
            foreach ($this->Xml->result->laps->lap as $lap) {
                if (isset($lap->distance)) {
                    $distance = round(((float) $lap->distance) / 1000, 3);
                    $seconds = $this->stringToDuration((string) $lap->duration);

                    if (($seconds / (float) $lap->distance) < 0.06) {
                        $seconds *= 60;
                    }

                    $this->Container->Rounds->add(new Round($distance, $seconds));
                }
            }
        }
    }

    private function parseSamples(): void
    {
        $num = 0;
        $interval = (int) $this->Xml->result->{'recording-rate'};

        if (isset($this->Xml->result->samples)) {
            foreach ($this->Xml->result->samples->sample as $sample) {
                $data = explode(',', (string) $sample->values);

                if (end($data) === '') {
                    array_pop($data);
                }

                $num = count($data);

                switch ((string) $sample->type) {
                    case 'HEARTRATE':
                        $this->Container->ContinuousData->HeartRate = NumericStringConverter::toNumbers($data);
                        break;

                    case 'ALTITUDE':
                        $this->Container->ContinuousData->Altitude = NumericStringConverter::toNumbers($data);
                        break;

                    case 'DISTANCE':
                        $this->Container->ContinuousData->Distance = array_map(fn (string $m): float => (float) $m / 1000, $data);
                        break;

                    case 'RUN_CADENCE':
                        $this->Container->ContinuousData->Cadence = NumericStringConverter::toNumbers($data);
                        break;
                }
            }
        }

        if ($interval > 0 && $num > 0) {
            $this->Container->ContinuousData->Time = range(0, ($num - 1) * $interval, $interval);
        }
    }

    /**
     * @param string $string "[[[z\d ]H:]i:]s[(.|,)u]"
     * @return float [s]
     */
    private function stringToDuration(string $string): float
    {
        return new Duration($string)->seconds();
    }
}
