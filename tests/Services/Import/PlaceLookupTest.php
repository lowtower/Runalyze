<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Component\Installation\PlaceIndexBuilder;
use App\Services\Import\PlaceLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

#[CoversClass(PlaceLookup::class)]
#[CoversClass(PlaceIndexBuilder::class)]
final class PlaceLookupTest extends TestCase
{
    private const array PLACES = [
        ['Houyet', 50.18619, 5.00762, 'PPLA3'],
        ['Celles', 50.22900, 4.98900, 'PPL'],
        ['Abandoned', 50.19000, 5.01000, 'PPLQ'],
        ['Tromsø', 69.64890, 18.95508, 'PPLA'],
        ['Tromsdalen', 69.64330, 19.00000, 'PPL'],
        ['Berlin', 52.52437, 13.41053, 'PPLC', '11000', 3426354],
        ['Berlin suburb', 52.52000, 13.30000, 'PPL', '11000', 900],
        ['Wilhelmstadt', 52.53000, 13.20000, 'PPLX', '11000', 37000],
        ['Al Karama', 25.24000, 55.30000, 'PPLX'],
        ['Dubai', 25.07725, 55.30927, 'PPLA'],
    ];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/places-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    #[TestWith([50.187, 5.008, 'Houyet'])]
    #[TestWith([50.191, 5.011, 'Houyet'], 'abandoned place is nearer')]
    #[TestWith([50.225, 4.99, 'Celles'])]
    #[TestWith([69.648, 18.975, 'Tromsø'], 'degrees of longitude are shorter in the north')]
    #[TestWith([52.53, 13.201, 'Berlin'], 'district of a municipality')]
    #[TestWith([25.24, 55.301, 'Al Karama'], 'district without known municipality')]
    #[TestWith([50.35, 5.00762, 'Celles'], '13 km away')]
    #[TestWith([50.45, 5.00762, null], '25 km away')]
    #[TestWith([-48.88, -123.39, null])]
    #[TestWith([NAN, 5.0, null])]
    public function testNearestPlace(float $latitude, float $longitude, ?string $place): void
    {
        $this->assertSame($place, $this->lookup()->findNearest($latitude, $longitude));
    }

    public function testIndexIsAvailable(): void
    {
        $this->assertTrue($this->lookup()->isAvailable());
    }

    public function testMissingIndexIsLoggedOnce(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $lookup = new PlaceLookup($this->directory . '/missing.sqlite', $logger);

        $this->assertFalse($lookup->isAvailable());
        $this->assertNull($lookup->findNearest(50.187, 5.008));
    }

    public function testArchiveWithoutPlacesIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('has no cities500.txt');

        $this->build('readme.txt', '');
    }

    public function testUnexpectedFormatIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Unexpected format');

        $this->build('cities500.txt', "1\tHouyet\n");
    }

    private function lookup(): PlaceLookup
    {
        $lines = array_map(
            static fn (array $place): string => implode("\t", ['1', $place[0], $place[0], '', $place[1], $place[2], 'P', $place[3], '', '', '', '', $place[4] ?? '', '', $place[5] ?? 0, '', '', '', '']) . "\n",
            self::PLACES
        );

        return new PlaceLookup($this->build('cities500.txt', implode('', $lines)));
    }

    private function build(string $entry, string $content): string
    {
        $zip = new ZipArchive();
        $zip->open($this->directory . '/places.zip', ZipArchive::CREATE);
        $zip->addFromString($entry, $content);
        $zip->close();
        new PlaceIndexBuilder()->build($this->directory . '/places.zip', $this->directory . '/places.sqlite');

        return $this->directory . '/places.sqlite';
    }
}
