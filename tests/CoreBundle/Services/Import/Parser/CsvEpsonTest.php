<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Parser\CsvEpson;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class CsvEpsonTest extends AbstractActivityParserTestCase
{
    /**
     * @var CsvEpson
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new CsvEpson();
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1575
     */
    #[\PHPUnit\Framework\Attributes\Group('importerEpson')]
    public function testEpsonFileWithDifferentArraySizes(): void
    {
        $this->parseFile($this->Parser, 'csv/Epson-different-array-sizes.csv');

        $sizeTimeData = count($this->Container->ContinuousData->Time);

        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->Distance, 'Distance array has wrong size.');
        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->Latitude, 'Latitude array has wrong size.');
        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->Longitude, 'Longitude array has wrong size.');
        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->Altitude, 'Altitude array has wrong size.');
        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->HeartRate, 'Heartrate array has wrong size.');
        $this->assertCount($sizeTimeData, $this->Container->ContinuousData->Cadence, 'Cadence array has wrong size.');
    }
}
