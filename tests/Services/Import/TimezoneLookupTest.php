<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Services\Import\PolygonLookup;
use App\Services\Import\TimezoneLookup;
use App\Services\Import\TimezoneLookupException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SQLite3;
use TypeError;

#[Group('dependsOn')]
#[Group('dependsOnTimezoneDatabase')]
#[Group('requiresSqlite')]
final class TimezoneLookupTest extends TestCase
{
    private TimezoneLookup $Lookup;

    protected function setUp(): void
    {
        $this->Lookup = new TimezoneLookup(__DIR__ . '/../../../data/timezone.sqlite');
    }

    public function testSilenceConstructor(): void
    {
        $lookup = new TimezoneLookup('here/is/no/timezone/database.sqlite');
        $lookup->silentExceptions();

        $this->assertFalse($lookup->isPossible());
        $this->assertSame([], $lookup->getTimezonesForCoordinate(13.41, 52.52));
    }

    public function testSilencedFailureIsLoggedOnceForAMissingDatabase(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Timezone lookup is not available.',
                $this->callback(function (array $context): bool {
                    $this->assertInstanceOf(TimezoneLookupException::class, $context['exception']);
                    $this->assertSame(TimezoneLookupException::TIMEZONE_DB_NOT_AVAILABLE, $context['exception']->getMessage());

                    return true;
                })
            );

        $lookup = new TimezoneLookup('missing.sqlite', true, $logger);

        $this->assertSame([], $lookup->getTimezonesForCoordinate(13.41, 52.52));
        $this->assertSame([], $lookup->getTimezonesForCoordinate(13.41, 52.52));
    }

    public function testSuccessfulLookupIsNotLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())
            ->method('warning');

        $lookup = new TimezoneLookup(__DIR__ . '/../../../data/timezone.sqlite', true, $logger);

        $this->assertSame(['Europe/Berlin'], $lookup->getTimezonesForCoordinate(13.41, 52.52));
    }

    public function testConstructorWithException(): void
    {
        $lookup = new TimezoneLookup('here/is/no/timezone/database.sqlite');

        $this->expectException(TimezoneLookupException::class);

        $lookup->isPossible();
    }

    public function testConstructorWithInvalidDatabase(): void
    {
        $lookup = new TimezoneLookup(__FILE__);
        $this->expectExceptionMessageIsOrContains(TimezoneLookupException::INVALID_DATABASE);

        $this->expectException(TimezoneLookupException::class);

        $lookup->isPossible();
    }

    public function testSimpleLocations(): void
    {
        $this->assertSame(['Europe/Berlin'], $this->Lookup->getTimezonesForCoordinate(13.41, 52.52));
        $this->assertSame(['America/Los_Angeles'], $this->Lookup->getTimezonesForCoordinate(-122.420706, 37.776685));
    }

    public function testBordersIslandsAndNonIntegralOffsets(): void
    {
        $this->assertSame(['Europe/Lisbon'], $this->Lookup->getTimezonesForCoordinate(-7.16, 38.88));
        $this->assertSame(['Europe/Madrid'], $this->Lookup->getTimezonesForCoordinate(-6.97, 38.88));
        $this->assertSame(['Asia/Kathmandu'], $this->Lookup->getTimezonesForCoordinate(85.324, 27.717));
        $this->assertSame(['Australia/Adelaide'], $this->Lookup->getTimezonesForCoordinate(138.60, -34.93));
        $this->assertSame(['Atlantic/Canary'], $this->Lookup->getTimezonesForCoordinate(-15.43, 28.12));
        $this->assertSame(['Europe/Amsterdam'], $this->Lookup->getTimezonesForCoordinate(4.692764, 52.835472));
    }

    public function testXinjiangUsesTheOfficialBeijingTime(): void
    {
        $this->assertSame(['Asia/Shanghai'], $this->Lookup->getTimezonesForCoordinate(87.62, 43.82));
        $this->assertSame(['Asia/Shanghai'], $this->Lookup->getTimezonesForCoordinate(75.99, 39.47));
    }

    public function testReturnsAllTimezonesWhereAreasOverlap(): void
    {
        $this->assertSame(['Asia/Hebron', 'Asia/Jerusalem'], $this->Lookup->getTimezonesForCoordinate(35.05, 32.03));
    }

    public function testNoGuessForOceanOrInvalidCoordinates(): void
    {
        $this->assertSame([], $this->Lookup->getTimezonesForCoordinate(0, 0));
        $this->assertSame([], $this->Lookup->getTimezonesForCoordinate(NAN, 1));
        $this->assertSame([], $this->Lookup->getTimezonesForCoordinate(0, INF));
        $this->assertSame([], $this->Lookup->getTimezonesForCoordinate(181, 0));
        $this->assertSame([], $this->Lookup->getTimezonesForCoordinate(1, -91));
    }

    public function testHoleAndExactBoundaryAreOutsideThePolygon(): void
    {
        $database = new SQLite3(':memory:');
        $this->createIndex($database);
        $this->addSquare($database, 1, 0, 10);
        $this->addSquare($database, 2, 4, 6);
        $lookup = new PolygonLookup($database);

        $this->assertSame(['Europe/Berlin'], $lookup->zones(3.999999, 5));
        $this->assertSame([], $lookup->zones(4, 5));
        $this->assertSame([], $lookup->zones(4.000001, 5));
        $this->assertSame([], $lookup->zones(5, 6));
        $this->assertSame([], $lookup->zones(10, 10));
        $this->assertSame(['Europe/Berlin'], $lookup->zones(7, 7));
    }

    public function testUnexpectedSourceIsRejected(): void
    {
        $database = new SQLite3(':memory:');
        $this->createIndex($database);
        $database->exec("UPDATE source SET sha256 = 'outdated'");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Unexpected timezone source.');
        new PolygonLookup($database);
    }

    public function testCorruptBlocksReturnNoTimezone(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'timezone-');
        $this->assertIsString($path);
        try {
            $database = new SQLite3($path);
            $this->createIndex($database);
            $this->addSquare($database, 1, 0, 10);
            $this->addSquare($database, 2, 1, 9);
            $database->exec("UPDATE edges SET polygon = 2, tzid = 'Europe/London' WHERE id = 2");
            $lookup = new TimezoneLookup($path);
            $this->assertSame(['Europe/Berlin', 'Europe/London'], $lookup->getTimezonesForCoordinate(5, 5));

            $database->exec("UPDATE edges SET points = X'00'");
            $lookup->silentExceptions();
            $this->assertSame([], $lookup->getTimezonesForCoordinate(5, 5));
            $lookup->silentExceptions(false);
            $this->expectException(TimezoneLookupException::class);
            $this->expectExceptionMessageIsOrContains(TimezoneLookupException::INVALID_DATABASE);
            $lookup->isPossible();
        } finally {
            unlink($path);
        }
    }

    private function createIndex(SQLite3 $database): void
    {
        $database->exec('CREATE TABLE source(sha256 TEXT)');
        $database->exec("INSERT INTO source VALUES ('" . PolygonLookup::DIGEST . "')");
        $database->exec('CREATE TABLE edges(id INTEGER PRIMARY KEY, polygon INTEGER, tzid TEXT, points BLOB)');
        $database->exec('CREATE VIRTUAL TABLE bounds USING rtree(id, west, east, south, north)');
    }

    private function addSquare(SQLite3 $database, int $id, int $min, int $max): void
    {
        $a = ($min + 180) * 1000000;
        $b = ($max + 180) * 1000000;
        $block = bin2hex(pack('V*', $a, $a, $b, $a, $b, $b, $a, $b, $a, $a));
        $database->exec("INSERT INTO edges VALUES ({$id}, 1, 'Europe/Berlin', X'{$block}')");
        $database->exec("INSERT INTO bounds VALUES ({$id}, 0, {$max}, {$min}, {$max})");
    }

    public function testInvalidLongitudeThrowsTypeError(): void
    {
        $this->expectException(TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid longitude to verify strict type enforcement.)
        $this->Lookup->getTimezonesForCoordinate('foo', 52.52);
    }

    public function testInvalidLatitudeThrowsTypeError(): void
    {
        $this->expectException(TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid latitude to verify strict type enforcement.)
        $this->Lookup->getTimezonesForCoordinate(13.41, 'bar');
    }

    public function testNumericStringLongitudeThrowsTypeError(): void
    {
        $this->expectException(TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid longitude to verify strict type enforcement.)
        $this->Lookup->getTimezonesForCoordinate('13.41', 52.52);
    }

    public function testNumericStringLatitudeThrowsTypeError(): void
    {
        $this->expectException(TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid latitude to verify strict type enforcement.)
        $this->Lookup->getTimezonesForCoordinate(13.41, '52.52');
    }
}
