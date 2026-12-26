<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Account;

use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;

#[Group('default')]
final class TimezoneIdsTest extends TestCase
{
    #[TestWith(['UTC', 0])]
    #[TestWith(['Europe/Berlin', 43])]
    public function testStoredIdsStayTheSame(string $name, int $id): void
    {
        $this->assertSame($id, TimezoneIds::idOf($name));
        $this->assertSame($name, TimezoneIds::NAMES[$id]);
    }

    public function testEveryNameIsAvailableAndHasOneId(): void
    {
        $this->assertSame(TimezoneIds::NAMES, array_unique(TimezoneIds::NAMES));

        foreach (TimezoneIds::NAMES as $name) {
            $this->assertSame($name, new DateTimeZone($name)->getName());
        }
    }

    #[TestWith(['Horsehead_Nebula/Magrathea'])]
    #[TestWith(['europe/berlin'])]
    public function testUnknownNameIsRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('The timezone "%s" is unknown.', $name));

        TimezoneIds::idOf($name);
    }
}
