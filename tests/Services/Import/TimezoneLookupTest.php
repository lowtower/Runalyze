<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Services\Import\TimezoneLookup;
use App\Services\Import\TimezoneLookupException;
use Psr\Log\LoggerInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnTimezoneDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class TimezoneLookupTest extends \PHPUnit\Framework\TestCase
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
        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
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

        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
    }

    public function testSuccessfulLookupIsNotLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())
            ->method('warning');

        $lookup = new TimezoneLookup(__DIR__ . '/../../../data/timezone.sqlite', true, $logger);

        $this->assertSame('Europe/Berlin', $lookup->getTimezoneForCoordinate(13.41, 52.52));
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
        $this->expectExceptionMessage(TimezoneLookupException::INVALID_DATABASE);

        $this->expectException(TimezoneLookupException::class);

        $lookup->isPossible();
    }

    public function testSimpleLocations(): void
    {
        $this->assertSame('Europe/Berlin', $this->Lookup->getTimezoneForCoordinate(13.41, 52.52));
        $this->assertSame('America/Los_Angeles', $this->Lookup->getTimezoneForCoordinate(-122.420706, 37.776685));
    }

    public function testBordersIslandsAndNonIntegralOffsets(): void
    {
        $this->assertSame('Europe/Lisbon', $this->Lookup->getTimezoneForCoordinate(-7.16, 38.88));
        $this->assertSame('Europe/Madrid', $this->Lookup->getTimezoneForCoordinate(-6.97, 38.88));
        $this->assertSame('Asia/Kathmandu', $this->Lookup->getTimezoneForCoordinate(85.324, 27.717));
        $this->assertSame('Australia/Adelaide', $this->Lookup->getTimezoneForCoordinate(138.60, -34.93));
        $this->assertSame('Atlantic/Canary', $this->Lookup->getTimezoneForCoordinate(-15.43, 28.12));
        $this->assertSame('Europe/Amsterdam', $this->Lookup->getTimezoneForCoordinate(4.692764, 52.835472));
    }

    public function testNoGuessForOceanOrInvalidCoordinates(): void
    {
        $this->assertNull($this->Lookup->getTimezoneForCoordinate(0, 0));
        $this->assertNull($this->Lookup->getTimezoneForCoordinate(NAN, 1));
        $this->assertNull($this->Lookup->getTimezoneForCoordinate(0, INF));
        $this->assertNull($this->Lookup->getTimezoneForCoordinate(181, 0));
        $this->assertNull($this->Lookup->getTimezoneForCoordinate(1, -91));
    }

    public function testInvalidLongitudeThrowsTypeError(): void
    {
        $this->expectException(\TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid longitude to verify strict type enforcement.)
        $this->Lookup->getTimezoneForCoordinate('foo', 52.52);
    }

    public function testInvalidLatitudeThrowsTypeError(): void
    {
        $this->expectException(\TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid latitude to verify strict type enforcement.)
        $this->Lookup->getTimezoneForCoordinate(13.41, 'bar');
    }

    public function testNumericStringLongitudeThrowsTypeError(): void
    {
        $this->expectException(\TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid longitude to verify strict type enforcement.)
        $this->Lookup->getTimezoneForCoordinate('13.41', 52.52);
    }

    public function testNumericStringLatitudeThrowsTypeError(): void
    {
        $this->expectException(\TypeError::class);

        // @phpstan-ignore argument.type (Intentionally invalid latitude to verify strict type enforcement.)
        $this->Lookup->getTimezoneForCoordinate(13.41, '52.52');
    }
}
