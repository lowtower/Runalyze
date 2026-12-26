<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\GpsDistanceCalculator;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class KmlGoogle extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    private string $CoordinatesXPath;

    /**
     * @var float [km]
     */
    private float $CurrentDistance = 0.0;

    public function __construct(?string $namespace = null)
    {
        parent::__construct();

        $this->setNamespace($namespace);
    }

    public function setNamespace(?string $namespace = 'kml'): void
    {
        $this->CoordinatesXPath = '//' . ($namespace !== null ? $namespace . ':.' : '') . 'coordinates';
    }

    public function parse(): void
    {
        $this->checkThatThereAreCoordinates();
        $this->parseCoordinates();
    }

    private function checkThatThereAreCoordinates(): void
    {
        $coordinates = $this->Xml->xpath($this->CoordinatesXPath);

        if (empty($coordinates)) {
            throw new UnsupportedFileException('Kml file must contain coordinates.');
        }
    }

    private function parseCoordinates(): void
    {
        foreach ($this->Xml->xpath($this->CoordinatesXPath) ?: [] as $coordinates) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $coordinates) ?: [];
            $lastPosition = null;

            foreach ($lines as $line) {
                $parts = explode(',', $line);
                $num = count($parts);

                if ($num !== 2 && $num !== 3) {
                    continue;
                }

                $latitude = NumericStringConverter::toNumber($parts[1]);
                $longitude = NumericStringConverter::toNumber($parts[0]);

                if ($latitude === null || $longitude === null || ($latitude == 0 && $longitude == 0)) {
                    continue;
                }

                if ($lastPosition !== null) {
                    $this->CurrentDistance += GpsDistanceCalculator::gpsDistance($latitude, $longitude, $lastPosition[0], $lastPosition[1]);
                }

                $this->Container->ContinuousData->Latitude[] = $latitude;
                $this->Container->ContinuousData->Longitude[] = $longitude;
                $this->Container->ContinuousData->Altitude[] = ($num > 2) ? NumericStringConverter::toNumber($parts[2]) : null;
                $this->Container->ContinuousData->Distance[] = $this->CurrentDistance;

                $lastPosition = [$latitude, $longitude];
            }
        }
    }
}
