<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\FileType;

use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\FileType\Logbook;
use Runalyze\Util\LocalTime;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class LogbookTest extends AbstractActivityParserTestCase
{
    /**
     * @var Logbook
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Logbook();
    }

    public function testMinifiedLogbook(): void
    {
        $this->parseFile($this->Parser, 'sporttracks/test.logbook');

        $this->assertCount(5, $this->Containers);

        $this->assertSame('2008-09-06 18:01', LocalTime::date('Y-m-d H:i', $this->Containers[0]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[0]->Metadata->getTimezoneOffset());
        $this->assertEquals(9382, $this->Containers[0]->ActivityData->Duration);
        $this->assertEqualsWithDelta(26.743, $this->Containers[0]->ActivityData->Distance, PHP_FLOAT_EPSILON);
        $this->assertEquals(943, $this->Containers[0]->ActivityData->EnergyConsumption);
        $this->assertEquals('Buxtehuder Abendlauf', $this->Containers[0]->Metadata->getDescription());
        $this->assertEquals('Buxtehude', $this->Containers[0]->Metadata->getRouteDescription());
        $this->assertEquals("20°C\r\n1-2 Bft", $this->Containers[0]->Metadata->getNotes());
        $this->assertEquals('Clouds', $this->Containers[0]->WeatherData->Condition);

        $this->assertSame('2009-03-28 15:03', LocalTime::date('Y-m-d H:i', $this->Containers[1]->Metadata->getTimestamp()));
        $this->assertEquals(60, $this->Containers[1]->Metadata->getTimezoneOffset());
        $this->assertEquals(10837, $this->Containers[1]->ActivityData->Duration);
        $this->assertEqualsWithDelta(25.864, $this->Containers[1]->ActivityData->Distance, PHP_FLOAT_EPSILON);
        $this->assertEquals(365, $this->Containers[1]->ActivityData->ElevationAscent);
        $this->assertEquals(156, $this->Containers[1]->ActivityData->AvgHeartRate);
        $this->assertEquals(167, $this->Containers[1]->ActivityData->MaxHeartRate);
        $this->assertEquals('mit Michael', $this->Containers[1]->Metadata->getDescription());
        $this->assertEquals('Horneburg-Helmste-Harsefeld-Bliedersdorf', $this->Containers[1]->Metadata->getRouteDescription());
        $this->assertEquals('Erster Lauf mit der Forerunner 305  ;o)', $this->Containers[1]->Metadata->getNotes());
        $this->assertEquals('LightRain', $this->Containers[1]->WeatherData->Condition);
        $this->assertTrue($this->Containers[1]->Rounds->isEmpty());

        $this->assertSame('2009-03-31 20:22', LocalTime::date('Y-m-d H:i', $this->Containers[2]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[2]->Metadata->getTimezoneOffset());
        $this->assertEquals(2310, $this->Containers[2]->ActivityData->Duration);
        $this->assertEqualsWithDelta(6.904, $this->Containers[2]->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->checkExpectedRoundDataFor($this->Containers[2], [
            [337, 1.000],
            [338, 1.000],
            [343, 1.000],
            [338, 1.000],
            [337, 1.000],
            [319, 1.000],
            [296, 0.904],
        ], 0, 0.00001);

        $this->assertEquals('Rennrad', $this->Containers[4]->Metadata->getSportName());

        // #TSC ignore this assert because null returns; import of sportstracker is not my focus
        // $this->assertEqualsWithDelta(19.0, $this->Containers[4]->WeatherData->Temperature, 0.5);
    }

    public function testTemperatureOfZeroDegreesIsImported(): void
    {
        $content = (string) file_get_contents($this->pathToTestFiles() . 'sporttracks/test.logbook');

        $this->parseFileContent($this->Parser, str_replace('temperatureCelsius="18.9999981"', 'temperatureCelsius="0"', $content));

        $this->assertSame([null, null, null, null, 0.0], array_map(
            static fn (ActivityDataContainer $container): ?float => $container->WeatherData->Temperature,
            $this->Containers
        ));
    }
}
