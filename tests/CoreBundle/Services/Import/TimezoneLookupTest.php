<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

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
        try {
            $this->assertEquals('Europe/Berlin', $this->Lookup->getTimezoneForCoordinate(13.41, 52.52));
            $this->assertEquals('America/Los_Angeles', $this->Lookup->getTimezoneForCoordinate(-122.420706, 37.776685));
        } catch (TimezoneLookupException $timezoneLookupException) {
            $this->markTestSkipped('Timezone lookup is not possible: ' . $timezoneLookupException->getMessage());
        }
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
