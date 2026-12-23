<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookupException;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnTimezoneDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class TimezoneLookupTest extends \PHPUnit\Framework\TestCase
{
    private TimezoneLookup $Lookup;

    private string $spatialiteExtensionName;

    protected function setUp(): void
    {
        $this->spatialiteExtensionName = getenv('SQLITE_MOD_SPATIALITE') ?: 'mod_spatialite.so';
        $this->Lookup = new TimezoneLookup(__DIR__ . '/../../../../data/timezone.sqlite', $this->spatialiteExtensionName);
    }

    public function testSilenceConstructor(): void
    {
        $lookup = new TimezoneLookup('here/is/no/timezone/database.sqlite', $this->spatialiteExtensionName);
        $lookup->silentExceptions();

        $this->assertFalse($lookup->isPossible());
        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
    }

    public function testSilencedFailureIsLoggedOnceForAMissingExtension(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Timezone lookup is not available.',
                $this->callback(function (array $context): bool {
                    $this->assertInstanceOf(TimezoneLookupException::class, $context['exception']);
                    $this->assertSame(TimezoneLookupException::SPATIALITE_NOT_AVAILABLE, $context['exception']->getMessage());

                    return true;
                })
            );

        $lookup = new TimezoneLookup(__DIR__ . '/../../../../data/timezone.sqlite', 'non-existant-extension.so', true, $logger);

        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
        $this->assertNull($lookup->getTimezoneForCoordinate(13.41, 52.52));
    }

    public function testSuccessfulLookupIsNotLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())
            ->method('warning');

        $lookup = new TimezoneLookup(__DIR__ . '/../../../../data/timezone.sqlite', $this->spatialiteExtensionName, true, $logger);

        $this->assertSame('Europe/Berlin', $lookup->getTimezoneForCoordinate(13.41, 52.52));
    }

    public function testConstructorWithException(): void
    {
        $lookup = new TimezoneLookup('here/is/no/timezone/database.sqlite', $this->spatialiteExtensionName);

        $this->expectException(TimezoneLookupException::class);

        $lookup->isPossible();
    }

    public function testConstructorWithWrongExtensionName(): void
    {
        $lookup = new TimezoneLookup(__DIR__ . '/../../../../data/timezone.sqlite', 'non-existant-extension.so');

        $this->expectException(TimezoneLookupException::class);

        $lookup->isPossible();
    }

    public function testSimpleLocations(): void
    {
        $this->assertSame('Europe/Berlin', $this->Lookup->getTimezoneForCoordinate(13.41, 52.52));
        $this->assertSame('America/Los_Angeles', $this->Lookup->getTimezoneForCoordinate(-122.420706, 37.776685));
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
