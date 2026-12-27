<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\Parser\XmlSuunto;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class XmlSuuntoTest extends AbstractActivityParserTestCase
{
    protected XmlSuunto $Parser;

    protected function setUp(): void
    {
        $this->Parser = new XmlSuunto();
    }

    #[DataProvider('unsupportedXmlProvider')]
    public function testRejectsUnsupportedXmlBeforeWrapping(string $content): void
    {
        $this->expectException(UnsupportedFileException::class);

        $this->Parser->setFileContent($content);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedXmlProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'no markup' => ['not XML'];
        yield 'DTD before header' => ['<!DOCTYPE header><header/><Samples/>'];
        yield 'unsupported encoding' => ['<?xml version="1.0" encoding="UTF-7"?><header/><Samples/>'];
        yield 'UTF-16' => [mb_convert_encoding('<header/><Samples/>', 'UTF-16LE', 'UTF-8')];
        yield 'unterminated declaration' => ['<?xml version="1.0"'];
    }

    public function testImportsWithoutXmlDeclaration(): void
    {
        $content = file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');
        $this->assertIsString($content);
        $end = strpos($content, '?>');
        $this->assertNotFalse($end);

        $this->parseFileContent($this->Parser, substr($content, $end + 2));

        $this->assertEqualsWithDelta(0.264, $this->Container->ActivityData->Distance, 0.001);
    }

    public function testPreservesLatin1Declaration(): void
    {
        $content = file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');
        $this->assertIsString($content);
        $end = strpos($content, '?>');
        $this->assertNotFalse($end);

        $content = '<?xml version="1.0" encoding="ISO-8859-1"?>'
            . '<!-- ' . "\xE4" . ' -->' . substr($content, $end + 2);

        $this->parseFileContent($this->Parser, $content);

        $this->assertEqualsWithDelta(0.264, $this->Container->ActivityData->Distance, 0.001);
    }

    public function testIncorrectXmlFile(): void
    {
        $this->Parser->setFileContent('<?xml version="1.0" encoding="utf-8"?><any><xml><file></file></xml></any>');

        $this->expectException(UnsupportedFileException::class);

        $this->Parser->parse();
    }

    public function testReducedAmbitFile(): void
    {
        $this->parseFile($this->Parser, 'xml/Suunto-Ambit-reduced.xml');

        $this->assertSame('2013-04-28 15:27', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));

        $this->assertEqualsWithDelta(0.264, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEquals(107, $this->Container->ActivityData->Duration);
        $this->assertEquals(151, $this->Container->ActivityData->ElapsedTime);
        $this->assertSame(461, $this->Container->ActivityData->EnergyConsumption);
        $this->assertEqualsWithDelta(131, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(143, $this->Container->ActivityData->MaxHeartRate);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);

        $this->assertEqualsWithDelta(0.264, end($this->Container->ContinuousData->Distance), 0.001);
    }

    public function testReducedAmbitFileWithLaps(): void
    {
        $this->parseFile($this->Parser, 'xml/Suunto-Ambit-with-laps-reduced.xml');

        $this->assertSame('2014-04-26 16:17', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));

        $this->assertEqualsWithDelta(5.013, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEquals(1551, $this->Container->ActivityData->Duration);
        $this->assertSame(361, $this->Container->ActivityData->EnergyConsumption);
        $this->assertEqualsWithDelta(111, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(123, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(86, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);

        $this->assertEqualsWithDelta(0.085, end($this->Container->ContinuousData->Distance), 0.001);

        $this->checkExpectedRoundData([
            [333, 1.002],
            [316, 1.000],
        ]);
    }

    public function testImportsActivityWithoutAltitude(): void
    {
        $content = file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');
        $this->assertIsString($content);

        $this->parseFileContent($this->Parser, (string) preg_replace('~<samples>.*</samples>~is', '<samples></samples>', $content));

        $this->assertEqualsWithDelta(0.264, $this->Container->ActivityData->Distance, 0.001);
        $this->assertSame([], $this->Container->ContinuousData->Altitude);
        $this->assertNull($this->Container->ContinuousData->IsAltitudeDataBarometric);
    }

    public function testAltitudeAtSeaLevelIsKept(): void
    {
        $content = (string) file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');

        $this->parseFileContent($this->Parser, (string) preg_replace('~<Altitude>[^<]*</Altitude>~', '<Altitude>0</Altitude>', $content), false);

        $this->assertContains(0, $this->Container->ContinuousData->Altitude);
        $this->assertSame([0], array_values(array_unique(array_filter($this->Container->ContinuousData->Altitude, is_int(...)))));
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $content = (string) file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');

        $this->parseFileContent($this->Parser, (string) preg_replace('~<Altitude>[^<]*</Altitude>~', '<Altitude>12.8</Altitude>', $content), false);

        $this->assertContains(12.8, $this->Container->ContinuousData->Altitude);
    }

    #[DataProvider('poolLengthProvider')]
    public function testPoolLengthIsStoredInCentimeters(string $poolLength, int $expected): void
    {
        $content = file_get_contents($this->pathToTestFiles() . 'xml/Suunto-Ambit-reduced.xml');
        $this->assertIsString($content);

        $this->parseFileContent($this->Parser, str_replace('</header>', "<PoolLength>{$poolLength}</PoolLength></header>", $content));

        $this->assertSame($expected, $this->Container->ActivityData->PoolLength);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function poolLengthProvider(): iterable
    {
        yield 'meters' => ['25', 2500];
        yield 'meters with decimals' => ['33.33', 3333];
        yield 'centimeters' => ['2500', 2500];
    }
}
