<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\Common\Data;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Parser\Activity\Common\Data\Metadata;

#[Group('import')]
final class MetadataTest extends TestCase
{
    #[DataProvider('invalidDates')]
    public function testInvalidDateKeepsTheKnownTimestamp(string $date): void
    {
        $metadata = new Metadata();
        $metadata->setTimestamp(1_700_000_000, 60);

        $metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($date);

        $this->assertSame(1_700_000_000, $metadata->getTimestamp());
        $this->assertSame(60, $metadata->getTimezoneOffset());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'with UTC suffix' => ['not-a-dateZ'];
        yield 'without UTC suffix' => ['not-a-date'];
    }
}
