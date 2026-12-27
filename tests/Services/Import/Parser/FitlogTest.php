<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\Parser\Fitlog;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class FitlogTest extends AbstractActivityParserTestCase
{
    protected Fitlog $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Fitlog();
    }

    public function testIncorrectXmlFile(): void
    {
        $this->Parser->setFileContent('<any><xml><file></file></xml></any>');

        $this->expectException(UnsupportedFileException::class);

        $this->Parser->parse();
    }

    public function testActivityWithoutDurationIsSkippedAndLogged(): void
    {
        $handler = new TestHandler();
        $this->Parser->setLogger(new Logger('import', [$handler]));

        $this->parseFileContent($this->Parser, '<FitnessWorkbook><AthleteLog>'
            . '<Activity StartTime="2013-12-10T00:00:00Z"/>'
            . '<Activity StartTime="2013-12-11T00:00:00Z"><Duration TotalSeconds="60"/></Activity>'
            . '</AthleteLog></FitnessWorkbook>');

        $this->assertSame(1, $this->Parser->getNumberOfActivities());
        $this->assertTrue($handler->hasWarningThatContains("Couldn't parse one of the fitlog activities"));
    }

    public function testSingleActivityWithoutTrackdata(): void
    {
        $this->parseFileContent($this->Parser, '<?xml version="1.0"?>
<FitnessWorkbook xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns="http://www.zonefivesoftware.com/xmlschemas/FitnessLogbook/v2">
  <AthleteLog>
    <Activity StartTime="2013-12-10T00:00:00-03:30">
      <Duration TotalSeconds="2420"/>
      <Distance TotalMeters="10000"/>
      <Calories TotalCal="565"/>
      <Category Name="Laufen"/>
      <Location Name=""/>
    </Activity>
  </AthleteLog>
</FitnessWorkbook>');

        $this->assertSame(1, $this->Parser->getNumberOfActivities());
        $this->assertSame('2013-12-10 00:00', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(-210, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('Laufen', $this->Container->Metadata->getSportName());

        $this->assertEquals(2420, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(10.0, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);
        $this->assertSame(565, $this->Container->ActivityData->EnergyConsumption);
    }

    public function testFileThatFailedBecauseOfDivisionByZero(): void
    {
        $this->parseFile($this->Parser, 'sporttracks/20110411_Laufeinheit_division_by_zero.fitlog');

        $this->assertSame('11-04-2011 18:52', gmdate('d-m-Y H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(1399, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(4.09, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(361, $this->Container->ActivityData->EnergyConsumption, 10);
        $this->assertEqualsWithDelta(161, $this->Container->ActivityData->AvgHeartRate, 2);
        $this->assertEqualsWithDelta(176, $this->Container->ActivityData->MaxHeartRate, 2);

        $this->checkExpectedRoundData([
            [0, 0.002],
            [331, 1.0],
            [340, 1.0],
            [355, 1.0],
            [332, 1.0],
            [39, 0.087],
        ]);
    }

    public function testIndoorSpinning(): void
    {
        $this->parseFile($this->Parser, 'sporttracks/spinning.fitlog');

        $this->assertSame('24-12-2015 12:48', gmdate('d-m-Y H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(1803, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.0, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(108, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(144, $this->Container->ActivityData->MaxHeartRate);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
    }

    public function testWithPauses(): void
    {
        $this->parseFile($this->Parser, 'sporttracks/with-pauses.fitlog');

        $this->assertSame('01-08-2008 10:02', gmdate('d-m-Y H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);

        $this->assertEquals(4384, $this->Container->ActivityData->Duration);
        $this->assertEquals(4384, end($this->Container->ContinuousData->Time));
        $this->assertEquals(4645, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(14.67, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->checkExpectedPauseData([
            [1408, 33, 150, 112],
            [1738, 228, 150, 108],
        ]);

        $this->assertEqualsWithDelta(4384, $this->Container->Rounds->getTotalDuration(), 30);
        $this->assertEqualsWithDelta(14.67, $this->Container->Rounds->getTotalDistance(), 1.0);
    }

    public function testMissingAltitudeIsNotImportedAsSeaLevel(): void
    {
        $content = '<?xml version="1.0"?><FitnessWorkbook><AthleteLog><Activity StartTime="2026-06-01T10:00:00Z"><Duration TotalSeconds="20"/><Distance TotalMeters="60"/>'
            . '<Track StartTime="2026-06-01T10:00:00Z"><pt tm="0" lat="49.77" lon="7.78" ele="12"/><pt tm="10" lat="49.7701" lon="7.78"/><pt tm="20" lat="49.7702" lon="7.78" ele="0"/></Track>'
            . '</Activity></AthleteLog></FitnessWorkbook>';

        $this->parseFileContent($this->Parser, $content, false);

        $this->assertSame([12, null, 0], $this->Container->ContinuousData->Altitude);
    }

    #[DataProvider('caloriesProvider')]
    public function testCaloriesOfLapsAreOnlyUsedWithoutTotal(string $total, int $expected): void
    {
        $this->parseFileContent($this->Parser, $this->activityWith(
            $total . '<Laps><Lap DurationSeconds="10"><Calories TotalCal="100"/></Lap><Lap DurationSeconds="10"><Calories TotalCal="50"/></Lap></Laps>'
        ), false);

        $this->assertSame($expected, $this->Container->ActivityData->EnergyConsumption);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function caloriesProvider(): iterable
    {
        yield 'only laps' => ['', 150];
        yield 'laps and total' => ['<Calories TotalCal="140"/>', 140];
    }

    #[DataProvider('temperatureProvider')]
    public function testTemperature(string $weather, ?int $expected): void
    {
        $this->parseFileContent($this->Parser, $this->activityWith($weather), false);

        $this->assertSame($expected, $this->Container->WeatherData->Temperature);
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function temperatureProvider(): iterable
    {
        yield 'zero degrees' => ['<Weather Temp="0"/>', 0];
        yield 'empty' => ['<Weather Temp=""/>', null];
        yield 'missing' => ['', null];
    }

    private function activityWith(string $elements): string
    {
        return '<?xml version="1.0"?><FitnessWorkbook><AthleteLog><Activity StartTime="2026-06-01T10:00:00Z"><Duration TotalSeconds="20"/><Distance TotalMeters="60"/>'
            . $elements . '</Activity></AthleteLog></FitnessWorkbook>';
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $content = '<?xml version="1.0"?><FitnessWorkbook><AthleteLog><Activity StartTime="2026-06-01T10:00:00Z"><Duration TotalSeconds="10"/><Distance TotalMeters="30"/>'
            . '<Track StartTime="2026-06-01T10:00:00Z"><pt tm="0" lat="49.77" lon="7.78" ele="12.8"/><pt tm="10" lat="49.7701" lon="7.78" ele="13.2"/></Track>'
            . '</Activity></AthleteLog></FitnessWorkbook>';

        $this->parseFileContent($this->Parser, $content, false);

        $this->assertSame([12.8, 13.2], $this->Container->ContinuousData->Altitude);
    }
}
